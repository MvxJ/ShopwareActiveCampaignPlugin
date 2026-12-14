<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Doctrine\DBAL\Exception as DbalException;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkImportStatusMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkSyncMessage;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Bulk lane: builds the payloads like SyncRecordsHandler, drops unchanged and skipped records and
 * submits the rest through the bulk writer. The rows stay pending until BulkImportStatusHandler
 * sees the finished batch.
 */
#[AsMessageHandler]
final readonly class BulkSyncHandler
{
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
        private SyncDispatcher $dispatcher,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(BulkSyncMessage $message): void
    {
        $now = new \DateTimeImmutable();
        $context = Context::createCLIContext();
        $writer = $this->registry->bulkWriter($message->entity, $message->remoteType);
        $connection = $this->resolver->get($message->connectionId, $context);
        if ($connection === null) {
            return;
        }

        if ($writer === null) {
            // The bulk writer was removed meanwhile: send record by record on the bulk lane.
            $this->dispatcher->dispatchRecords($message->entity, $message->remoteType, $message->connectionId, $message->entityIds, Lane::Bulk);

            return;
        }

        $keys = [];
        foreach ($message->entityIds as $entityId) {
            $keys[$entityId] = new SyncStateKey($message->entity, $entityId, $message->connectionId, $message->remoteType);
        }

        if (!ConnectionResolver::isUsable($connection)) {
            foreach ($keys as $key) {
                $this->recorder->skipped($key, SkipReason::CONNECTION_INACTIVE, $now);
            }

            return;
        }

        $states = $this->store->findMany($message->entity, $message->entityIds, $message->connectionId, $message->remoteType);

        try {
            $client = $this->clientProvider->forConnection($message->connectionId);
            $built = $this->payloadFactory->build($message->entity, $message->remoteType, $message->entityIds, $connection, $context);
            $module = $this->payloadFactory->module($message->entity, $message->remoteType);

            $payloads = [];
            $hashes = [];
            $single = [];
            foreach ($keys as $entityId => $key) {
                $payload = $built[$entityId] ?? null;
                if ($payload === null) {
                    continue;
                }

                $skip = $payload instanceof SkipReason ? $payload : $this->gate->check($payload, $module, $connection, $context);
                if ($skip !== null) {
                    $this->recorder->skipped($key, $skip->code, $now);

                    continue;
                }

                if (($states[$entityId] ?? null)?->payloadHash === $payload->hash) {
                    FailureRecorder::ignoringDeletedRecords(fn () => $this->store->resolveUnchanged($key, $payload->hash, $now));

                    continue;
                }

                if ($writer instanceof BulkEligibilityInterface && !$writer->acceptsBulk($payload->payload, $states[$entityId] ?? null)) {
                    $single[] = (string) $entityId;

                    continue;
                }

                $payloads[$entityId] = $payload->payload;
                $hashes[$entityId] = $payload->hash;
            }

            $this->dispatcher->dispatchRecordMessages($message->remoteType, $message->entity, $message->connectionId, $single, Lane::Bulk);

            if ($payloads === []) {
                return;
            }

            $submissions = $writer->submit($client, $connection, $payloads);
        } catch (DbalException $error) {
            throw $error;
        } catch (\Throwable $error) {
            $failure = $this->classifier->classify($error);
            if ($failure->outcome === FailureOutcome::RateLimited && $message->rateLimitDeferrals < AbstractSyncRecordsMessage::MAX_RATE_LIMIT_DEFERRALS) {
                $this->dispatcher->dispatch(
                    new BulkSyncMessage($message->connectionId, $message->entity, $message->remoteType, $message->entityIds, $message->rateLimitDeferrals + 1),
                    $this->policy->rateLimitDelayMs($failure->retryAfterSeconds ?? 1),
                );

                return;
            }

            foreach ($keys as $entityId => $key) {
                $this->recorder->failed($key, $states[$entityId] ?? null, $failure, $now);
            }

            return;
        }

        foreach ($submissions as $submission) {
            $this->dispatcher->dispatch(
                new BulkImportStatusMessage(
                    $message->connectionId,
                    $message->entity,
                    $message->remoteType,
                    $submission->batchId,
                    array_intersect_key($hashes, array_flip($submission->entityIds)),
                    $now->getTimestamp(),
                ),
                BulkImportStatusMessage::CHECK_DELAY_SECONDS * 1000,
            );
        }

        $this->logger->info('ActiveCampaign bulk sync submitted', [
            'connectionId' => $message->connectionId,
            'entity' => $message->entity->value,
            'remoteType' => $message->remoteType->value,
            'records' => \count($payloads),
            'batches' => array_map(static fn (BulkSubmission $submission): string => $submission->batchId, $submissions),
        ]);
    }
}
