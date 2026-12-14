<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Doctrine\DBAL\Exception as DbalException;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Sync\Queue\BulkImportStatusMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Polls a submitted bulk batch every minute for at most a day and records the result per record.
 */
#[AsMessageHandler]
final readonly class BulkImportStatusHandler
{
    public function __construct(
        private ConnectionClientProvider $clientProvider,
        private SyncProcessorRegistry $registry,
        private SyncStateStore $store,
        private FailureClassifier $classifier,
        private FailureRecorder $recorder,
        private SyncRetryPolicy $policy,
        private SyncDispatcher $dispatcher,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(BulkImportStatusMessage $message): void
    {
        $now = new \DateTimeImmutable();
        $writer = $this->registry->bulkWriter($message->entity, $message->remoteType);
        $entityIds = array_map('strval', array_keys($message->hashes));
        $states = $this->store->findMany($message->entity, $entityIds, $message->connectionId, $message->remoteType);

        try {
            if ($writer === null) {
                throw new \LogicException(\sprintf('No bulk writer for %s %s.', $message->entity->value, $message->remoteType->value));
            }
            $outcome = $writer->resolve($this->clientProvider->forConnection($message->connectionId), $message->connectionId, $message->batchId, $entityIds);
        } catch (DbalException $error) {
            throw $error;
        } catch (\Throwable $error) {
            $failure = $this->classifier->classify($error);
            if ($failure->outcome === FailureOutcome::RateLimited || $failure->outcome === FailureOutcome::Retry) {
                $this->checkAgain($message, $now, $failure->retryAfterSeconds);

                return;
            }

            foreach ($entityIds as $entityId) {
                $this->recorder->failed($this->key($message, $entityId), $states[$entityId] ?? null, $failure, $now);
            }

            return;
        }

        if ($outcome === null) {
            $this->checkAgain($message, $now);

            return;
        }

        $followUps = [];
        foreach ($message->hashes as $entityId => $hash) {
            $entityId = (string) $entityId;
            $key = $this->key($message, $entityId);
            $result = $outcome->synced[$entityId] ?? null;
            if ($result !== null) {
                $stillPending = false;
                FailureRecorder::ignoringDeletedRecords(function () use ($key, $result, $hash, $now, &$stillPending): void {
                    $stillPending = $this->store->markSynced($key, $result->remoteId, $result->remoteRefsPatch, $hash, $now);
                });
                if ($stillPending) {
                    $followUps[] = $entityId;
                }

                continue;
            }

            $failure = isset($outcome->failed[$entityId])
                ? new Failure(FailureOutcome::GiveUp, 'bulk_row_error', $outcome->failed[$entityId])
                : new Failure(FailureOutcome::Retry, 'bulk_result_missing', 'The record is missing in the result of bulk batch ' . $message->batchId . '.');
            $this->recorder->failed($key, $states[$entityId] ?? null, $failure, $now);
        }

        if ($followUps !== []) {
            $this->dispatcher->dispatchRecords($message->entity, $message->remoteType, $message->connectionId, $followUps);
        }

        $this->logger->info('ActiveCampaign bulk batch finished', [
            'connectionId' => $message->connectionId,
            'batchId' => $message->batchId,
            'synced' => \count($outcome->synced),
            'failed' => \count($message->hashes) - \count($outcome->synced),
        ]);
    }

    private function checkAgain(BulkImportStatusMessage $message, \DateTimeImmutable $now, ?int $retryAfterSeconds = null): void
    {
        if ($now->getTimestamp() - $message->submittedAt < BulkImportStatusMessage::MAX_AGE_SECONDS) {
            $delayMs = $retryAfterSeconds === null
                ? BulkImportStatusMessage::CHECK_DELAY_SECONDS * 1000
                : $this->policy->rateLimitDelayMs($retryAfterSeconds);
            $this->dispatcher->dispatch($message, $delayMs);

            return;
        }

        $failure = new Failure(FailureOutcome::Retry, 'bulk_timeout', 'Bulk batch ' . $message->batchId . ' did not finish within a day.');
        $entityIds = array_map('strval', array_keys($message->hashes));
        $states = $this->store->findMany($message->entity, $entityIds, $message->connectionId, $message->remoteType);
        foreach ($entityIds as $entityId) {
            $this->recorder->failed($this->key($message, $entityId), $states[$entityId] ?? null, $failure, $now);
        }
    }

    private function key(BulkImportStatusMessage $message, string $entityId): SyncStateKey
    {
        return new SyncStateKey($message->entity, $entityId, $message->connectionId, $message->remoteType);
    }
}
