<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Requeues failed records whose retry time has come (scheduled task) and pending records whose
 * message was lost (purged queue, changed transport). Also the manual retry of the administration
 * and the command line.
 */
final readonly class FailedSyncRetrier
{
    public const BATCH_SIZE = 500;

    public function __construct(
        private SyncStateStore $store,
        private SyncDispatcher $dispatcher,
        #[Autowire(param: 'mvx_active_campaign.sync.stale_pending_seconds')]
        private int $stalePendingSeconds,
    ) {
    }

    /**
     * @return int number of records requeued
     */
    public function run(\DateTimeImmutable $now): int
    {
        $due = $this->requeue($this->store->findDueForRetry($now, self::BATCH_SIZE), $now, false, Lane::Live);

        // Lost messages go to the bulk lane: a long bulk backlog must not crowd out live changes.
        $stale = $this->store->findStalePending($now->modify('-' . $this->stalePendingSeconds . ' seconds'), self::BATCH_SIZE);

        return $due + $this->requeue($stale, $now, false, Lane::Bulk);
    }

    /**
     * Manual retry of the failed records of a connection; with $includeGivenUp also the records
     * that are no longer retried automatically (their attempts start again at zero).
     *
     * @return int number of records requeued
     */
    public function retry(string $connectionId, ?SyncEntity $entity, bool $includeGivenUp, \DateTimeImmutable $now): int
    {
        $total = 0;
        do {
            $records = $this->store->findFailed($connectionId, $entity, $includeGivenUp, self::BATCH_SIZE);
            $total += $this->requeue($records, $now, true, Lane::Live);
        } while (\count($records) === self::BATCH_SIZE);

        return $total;
    }

    /**
     * Manual retry of single sync state rows (administration), whatever their status; attempts
     * start again at zero.
     *
     * @param list<string> $ids sync state row ids (hex)
     *
     * @return int number of records requeued
     */
    public function retryIds(array $ids, \DateTimeImmutable $now): int
    {
        return $this->requeue($this->store->findByIds($ids), $now, true, Lane::Live);
    }

    /**
     * @param list<SyncStateRecord> $records
     */
    private function requeue(array $records, \DateTimeImmutable $now, bool $resetAttempts, Lane $lane): int
    {
        $records = array_values(array_filter($records, static fn (SyncStateRecord $record): bool => SyncDispatcher::supports($record->remoteType)));
        if ($records === []) {
            return 0;
        }

        $this->store->markRequeued(array_map(static fn (SyncStateRecord $record): string => $record->id, $records), $now, $resetAttempts);

        $groups = [];
        foreach ($records as $record) {
            $groups[$record->connectionId . '|' . $record->entity->value . '|' . $record->remoteType->value][] = $record;
        }

        foreach ($groups as $group) {
            $first = $group[0];
            $this->dispatcher->dispatchRecords(
                $first->entity,
                $first->remoteType,
                $first->connectionId,
                array_map(static fn (SyncStateRecord $record): string => $record->entityId, $group),
                $lane,
            );
        }

        return \count($records);
    }
}
