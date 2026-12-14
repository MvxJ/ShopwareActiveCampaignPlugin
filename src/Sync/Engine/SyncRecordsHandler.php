<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Handles every AbstractSyncRecordsMessage: connection, current payloads (PayloadFactory), gate,
 * change detection, per-record lock, write, sync state. One record's error never fails the others;
 * API errors are recorded in the sync state (FailureClassifier), only database errors reach the
 * Messenger retry.
 */
#[AsMessageHandler]
final readonly class SyncRecordsHandler
{
    public const BUSY_DELAY_MS = 5000;

    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clientProvider,
        private PayloadFactory $payloadFactory,
        private SyncProcessorRegistry $registry,
        private SyncGate $gate,
        private SyncStateStore $store,
        private FailureClassifier $classifier,
        private FailureRecorder $recorder,
        private SyncRetryPolicy $policy,
        private RecordLock $lock,
        private SyncDispatcher $dispatcher,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
        #[Autowire(param: 'mvx_active_campaign.sync.debounce_seconds')]
        private int $debounceSeconds,
    ) {
    }

    public function __invoke(AbstractSyncRecordsMessage $message): void
    {
        $started = hrtime(true);
        $now = new \DateTimeImmutable();
        $context = Context::createCLIContext();
        $remoteType = $message::remoteType();
        $counts = ['synced' => 0, 'unchanged' => 0, 'skipped' => 0, 'failed' => 0, 'deferred' => 0, 'gone' => 0];

        $connection = $this->resolver->get($message->connectionId, $context);
        if ($connection === null) {
            // Connection deleted: its sync state is gone with it.
            return;
        }

        $keys = [];
        foreach ($message->entityIds as $entityId) {
            $keys[$entityId] = new SyncStateKey($message->entity, $entityId, $message->connectionId, $remoteType);
        }

        if (!ConnectionResolver::isUsable($connection)) {
            foreach ($keys as $key) {
                $this->recorder->skipped($key, SkipReason::CONNECTION_INACTIVE, $now);
            }
            $this->log($message, ['skipped' => \count($keys)] + $counts, $started);

            return;
        }

        $states = $this->store->findMany($message->entity, $message->entityIds, $message->connectionId, $remoteType);
        $writer = $this->registry->writer($message->entity, $remoteType);

        try {
            $client = $this->clientProvider->forConnection($message->connectionId);
            $built = $this->payloadFactory->build($message->entity, $remoteType, $message->entityIds, $connection, $context);
        } catch (DbalException $error) {
            throw $error;
        } catch (\Throwable $error) {
            $failure = $this->classifier->classify($error);
            foreach ($keys as $entityId => $key) {
                $this->recorder->failed($key, $states[$entityId] ?? null, $failure, $now);
            }
            $this->log($message, ['failed' => \count($keys)] + $counts, $started);

            return;
        }

        $module = $this->payloadFactory->module($message->entity, $remoteType);
        $deferred = [];
        $followUps = [];
        $ids = array_keys($keys);

        foreach ($ids as $index => $entityId) {
            $key = $keys[$entityId];
            $payload = $built[$entityId] ?? null;
            if ($payload === null) {
                ++$counts['gone'];

                continue;
            }

            $skip = $payload instanceof SkipReason ? $payload : $this->gate->check($payload, $module, $connection, $context);
            if ($skip !== null || $writer === null) {
                $this->recorder->skipped($key, $skip === null ? SkipReason::NO_BUILDER : $skip->code, $now);
                ++$counts['skipped'];

                continue;
            }

            $state = $states[$entityId] ?? null;
            if ($state !== null && $state->payloadHash === $payload->hash) {
                FailureRecorder::ignoringDeletedRecords(fn () => $this->store->resolveUnchanged($key, $payload->hash, $now));
                ++$counts['unchanged'];

                continue;
            }

            $lock = $this->lock->acquire($key);
            if ($lock === null) {
                $deferred[] = $entityId;
                ++$counts['deferred'];

                continue;
            }

            try {
                $result = $writer->write($client, $key, $payload->payload, $state);
                if ($this->store->markSynced($key, $result->remoteId, $result->remoteRefsPatch, $payload->hash, $now)) {
                    $followUps[] = $entityId;
                }
                ++$counts['synced'];
            } catch (ForeignKeyConstraintViolationException) {
                ++$counts['gone'];
            } catch (DbalException $error) {
                throw $error;
            } catch (\Throwable $error) {
                $failure = $this->classifier->classify($error);
                if ($failure->outcome === FailureOutcome::RateLimited && $message->rateLimitDeferrals < AbstractSyncRecordsMessage::MAX_RATE_LIMIT_DEFERRALS) {
                    $remaining = array_slice($ids, $index);
                    $this->dispatcher->dispatch(
                        $message->withIds($remaining, $message->rateLimitDeferrals + 1),
                        $this->policy->rateLimitDelayMs($failure->retryAfterSeconds ?? 1),
                    );
                    $counts['deferred'] += \count($remaining);

                    break;
                }

                if ($failure->outcome === FailureOutcome::AccountBlocked) {
                    foreach (array_slice($ids, $index) as $failedId) {
                        $this->recorder->failed($keys[$failedId], $states[$failedId] ?? null, $failure, $now);
                        ++$counts['failed'];
                    }

                    break;
                }

                $this->recorder->failed($key, $state, $failure, $now);
                ++$counts['failed'];
            } finally {
                $lock->release();
            }
        }

        if ($deferred !== []) {
            $this->dispatcher->dispatch($message->withIds($deferred), self::BUSY_DELAY_MS);
        }

        if ($followUps !== []) {
            // A newer change arrived while this one was sent.
            $this->dispatcher->dispatch($message->withIds($followUps, 0), $this->debounceSeconds * 1000);
        }

        $this->log($message, $counts, $started);
    }

    /**
     * @param array<string, int> $counts
     */
    private function log(AbstractSyncRecordsMessage $message, array $counts, int $started): void
    {
        $this->logger->info('ActiveCampaign sync message handled', [
            'message' => $message::class,
            'connectionId' => $message->connectionId,
            'entity' => $message->entity->value,
            'remoteType' => $message::remoteType()->value,
            'lane' => $message->lane->value,
            'ids' => $message->entityIds,
            'counts' => $counts,
            'durationMs' => (int) ((hrtime(true) - $started) / 1_000_000),
        ]);
    }
}
