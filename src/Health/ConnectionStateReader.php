<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Health;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Sync\Resync\SyncRunStore;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Local state of the connections for the status command and the health check: connection status,
 * last test, since when it fails, sync counts per remote type and the latest resync run. Reads the
 * database only (no ActiveCampaign call); two queries per connection.
 *
 * @phpstan-type Counts array{pending: int, synced: int, failed: int, skipped: int, givenUp: int}
 * @phpstan-type ConnectionState array{id: string, name: string, active: bool, status: string, accountName: string|null, lastTestedAt: string|null, lastTestError: string|null, unhealthySince: string|null, healthAlertedAt: string|null, totals: Counts, types: array<string, array{pending: int, synced: int, failed: int, skipped: int, givenUp: int, lastSyncedAt: string|null}>, latestRun: array<string, mixed>|null}
 */
final readonly class ConnectionStateReader
{
    public function __construct(
        private Connection $connection,
        private SyncRunStore $runs,
    ) {
    }

    /**
     * @param list<string>|null $ids connection ids; null: every connection
     *
     * @return list<ConnectionState>
     */
    public function read(?array $ids = null): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `id`, `name`, `active`, `status`, `account_name`, `last_tested_at`, `last_test_error`, `unhealthy_since`, `health_alerted_at`
             FROM `activecampaign_connection` ORDER BY `name`',
        );
        $states = [];
        foreach ($rows as $row) {
            $id = Uuid::fromBytesToHex(self::text($row['id']));
            if ($ids === null || \in_array($id, $ids, true)) {
                $states[] = $this->state($id, $row);
            }
        }

        return $states;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return ConnectionState
     */
    private function state(string $id, array $row): array
    {
        $empty = ['pending' => 0, 'synced' => 0, 'failed' => 0, 'skipped' => 0, 'givenUp' => 0];
        $totals = $empty;
        $types = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT `remote_type`, `status`, COUNT(*) AS `count`, MAX(`synced_at`) AS `last_synced_at`,
                    SUM(`status` = :failed AND `next_attempt_at` IS NULL) AS `given_up`
             FROM `activecampaign_sync_state` WHERE `connection_id` = :connectionId GROUP BY `remote_type`, `status`',
            ['connectionId' => $row['id'], 'failed' => SyncStatus::Failed->value],
        ) as $count) {
            $type = self::text($count['remote_type']);
            $status = self::text($count['status']);
            $types[$type] ??= $empty + ['lastSyncedAt' => null];
            if (\array_key_exists($status, $empty)) {
                $types[$type][$status] += self::int($count['count']);
                $totals[$status] += self::int($count['count']);
            }
            $types[$type]['givenUp'] += self::int($count['given_up']);
            $totals['givenUp'] += self::int($count['given_up']);
            $synced = self::atom($count['last_synced_at']);
            if ($synced !== null && ($types[$type]['lastSyncedAt'] === null || $synced > $types[$type]['lastSyncedAt'])) {
                $types[$type]['lastSyncedAt'] = $synced;
            }
        }
        ksort($types);

        return [
            'id' => $id,
            'name' => self::text($row['name']),
            'active' => (bool) $row['active'],
            'status' => self::text($row['status']),
            'accountName' => \is_string($row['account_name']) ? $row['account_name'] : null,
            'lastTestedAt' => self::atom($row['last_tested_at']),
            'lastTestError' => \is_string($row['last_test_error']) ? $row['last_test_error'] : null,
            'unhealthySince' => self::atom($row['unhealthy_since']),
            'healthAlertedAt' => self::atom($row['health_alerted_at']),
            'totals' => $totals,
            'types' => $types,
            'latestRun' => $this->runs->latest($id, 1)[0] ?? null,
        ];
    }

    private static function atom(mixed $value): ?string
    {
        return \is_string($value) ? (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format(\DATE_ATOM) : null;
    }

    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
