<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Mvx\ActiveCampaign\Connection\Write\ConnectionStatusRecorder;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Writes failures and skips into the sync state and logs them (ids and codes only, no payloads).
 * Rows of records deleted in the meantime are ignored (foreign key violation).
 */
final readonly class FailureRecorder
{
    public function __construct(
        private SyncStateStore $store,
        private SyncRetryPolicy $policy,
        private ConnectionStatusRecorder $connectionStatus,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Rate limit failures are recorded like temporary errors (when the deferral limit is reached).
     */
    public function failed(SyncStateKey $key, ?SyncStateRecord $state, Failure $failure, \DateTimeImmutable $now): void
    {
        if ($failure->code === 'authentication') {
            $this->connectionStatus->markInvalidCredentials($key->connectionId, $failure->message);
        }

        $attemptsBefore = $state === null ? 0 : $state->attempts;
        $nextAttemptAt = $failure->outcome === FailureOutcome::GiveUp ? null : $this->policy->nextAttemptAt($attemptsBefore, $now);

        if (!self::ignoringDeletedRecords(fn () => $this->store->markFailed($key, $failure->code, $failure->message, $nextAttemptAt, $now))) {
            return;
        }

        $context = [
            'connectionId' => $key->connectionId,
            'entity' => $key->entity->value,
            'entityId' => $key->entityId,
            'remoteType' => $key->remoteType->value,
            'errorCode' => $failure->code,
            'attempt' => $attemptsBefore + 1,
            'nextAttemptAt' => $nextAttemptAt?->format(\DATE_ATOM),
        ];

        if ($failure->outcome === FailureOutcome::Internal || $failure->outcome === FailureOutcome::AccountBlocked) {
            $this->logger->error('ActiveCampaign sync failed: ' . $failure->message, $context + ['exception' => $failure->exception]);
        } elseif ($nextAttemptAt === null) {
            $this->logger->error('ActiveCampaign sync gave up', $context);
        } else {
            $this->logger->warning('ActiveCampaign sync failed, retry scheduled', $context);
        }
    }

    public function skipped(SyncStateKey $key, string $reasonCode, \DateTimeImmutable $now): void
    {
        self::ignoringDeletedRecords(fn () => $this->store->markSkipped($key, $reasonCode, $now));
    }

    /**
     * Runs a state write; returns false when the record was deleted meanwhile.
     */
    public static function ignoringDeletedRecords(callable $write): bool
    {
        try {
            $write();

            return true;
        } catch (ForeignKeyConstraintViolationException) {
            return false;
        }
    }
}
