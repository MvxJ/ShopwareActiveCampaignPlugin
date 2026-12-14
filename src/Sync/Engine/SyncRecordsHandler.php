<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Handles every AbstractSyncRecordsMessage: connection, current payloads (PayloadFactory), gate,
 * change detection, per-record lock, write, sync state. One record's error never fails the others;
 * API errors are recorded in the sync state (FailureClassifier), only database errors reach the
 * Messenger retry.
 *
 * With a BatchWriterInterface for the type, the records that passed gate, change detection and
 * lock are sent with one writeMany() call; its results are recorded per record, rate limited
 * records are requeued.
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
        $batchWriter = $this->registry->batchWriter($message->entity, $remoteType);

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
        /** @var array<string, array{record: BatchRecord, hash: string, lock: LockInterface}> $batch */
        $batch = [];

        foreach ($ids as $index => $entityId) {
            $key = $keys[$entityId];
            $payload = $built[$entityId] ?? null;
            if ($payload === null) {
                ++$counts['gone'];

                continue;
            }

            $skip = $payload instanceof SkipReason ? $payload : $this->gate->check($payload, $module, $connection, $context);
            if ($skip !== null || ($writer === null && $batchWriter === null)) {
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

            if ($batchWriter !== null || $writer === null) {
                $batch[$entityId] = ['record' => new BatchRecord($key, $payload->payload, $state), 'hash' => $payload->hash, 'lock' => $lock];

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
            } catch (SkipRecordException $skip) {
                $this->recorder->skipped($key, $skip->reasonCode, $now);
                ++$counts['skipped'];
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

        if ($batch !== [] && $batchWriter !== null) {
            $followUps = [...$followUps, ...$this->writeBatch($batchWriter, $client, $connection, $message, $batch, $now, $counts)];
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
     * @param non-empty-array<string, array{record: BatchRecord, hash: string, lock: LockInterface}> $batch
     * @param array<string, int>                                                                     $counts
     *
     * @return list<string> ids that need a follow-up message
     */
    private function writeBatch(
        BatchWriterInterface $writer,
        ActiveCampaignClient $client,
        ConnectionEntity $connection,
        AbstractSyncRecordsMessage $message,
        array $batch,
        \DateTimeImmutable $now,
        array &$counts,
    ): array {
        $followUps = [];
        $requeue = [];
        $retryAfter = 1;

        try {
            try {
                $results = $writer->writeMany($client, $connection, array_map(static fn (array $item): BatchRecord => $item['record'], $batch));
            } catch (DbalException $error) {
                throw $error;
            } catch (\Throwable $error) {
                $results = array_fill_keys(array_keys($batch), $error);
            }

            foreach ($batch as $entityId => $item) {
                $entityId = (string) $entityId;
                $record = $item['record'];
                $result = $results[$entityId] ?? new \LogicException(\sprintf('%s returned no result for %s.', $writer::class, $entityId));
                if ($result instanceof WriteResult) {
                    try {
                        if ($this->store->markSynced($record->key, $result->remoteId, $result->remoteRefsPatch, $item['hash'], $now)) {
                            $followUps[] = $entityId;
                        }
                        ++$counts['synced'];
                    } catch (ForeignKeyConstraintViolationException) {
                        ++$counts['gone'];
                    }

                    continue;
                }
                if ($result instanceof DbalException) {
                    throw $result;
                }

                $failure = $this->classifier->classify($result);
                if ($failure->outcome === FailureOutcome::RateLimited && $message->rateLimitDeferrals < AbstractSyncRecordsMessage::MAX_RATE_LIMIT_DEFERRALS) {
                    $requeue[] = $entityId;
                    $retryAfter = max($retryAfter, $failure->retryAfterSeconds ?? 1);
                    ++$counts['deferred'];

                    continue;
                }
                $this->recorder->failed($record->key, $record->state, $failure, $now);
                ++$counts['failed'];
            }
        } finally {
            foreach ($batch as $item) {
                $item['lock']->release();
            }
        }

        if ($requeue !== []) {
            $this->dispatcher->dispatch($message->withIds($requeue, $message->rateLimitDeferrals + 1), $this->policy->rateLimitDelayMs($retryAfter));
        }

        return $followUps;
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
