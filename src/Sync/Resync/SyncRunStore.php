<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Resync;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Plain SQL access to activecampaign_sync_run: the per-connection resync runs started in the
 * administration (manually, by the setup or automatically after a connection change).
 */
final readonly class SyncRunStore
{
    public const TABLE = 'activecampaign_sync_run';
    public const STATUS_QUEUED = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_DONE = 'done';
    public const STATUS_FAILED = 'failed';

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param list<string> $types remote type values
     */
    public function create(string $connectionId, ?string $salesChannelId, array $types, bool $force, ResyncTrigger $trigger, \DateTimeImmutable $now): string
    {
        $id = Uuid::randomHex();
        $this->connection->insert(self::TABLE, [
            'id' => Uuid::fromHexToBytes($id),
            'connection_id' => Uuid::fromHexToBytes($connectionId),
            'sales_channel_id' => $salesChannelId === null ? null : Uuid::fromHexToBytes($salesChannelId),
            'types' => json_encode(array_values($types), \JSON_THROW_ON_ERROR),
            '`force`' => $force ? 1 : 0,
            'status' => self::STATUS_QUEUED,
            '`trigger`' => $trigger->value,
            'created_at' => self::date($now),
        ]);

        return $id;
    }

    /**
     * Whether a run for the scope is queued or running (debounce of automatic runs).
     */
    public function hasActive(string $connectionId, ?string $salesChannelId): bool
    {
        $sql = 'SELECT 1 FROM `' . self::TABLE . '` WHERE `connection_id` = :connectionId AND `status` IN (:active)';
        $parameters = ['connectionId' => Uuid::fromHexToBytes($connectionId), 'active' => [self::STATUS_QUEUED, self::STATUS_RUNNING]];
        if ($salesChannelId !== null) {
            $sql .= ' AND (`sales_channel_id` IS NULL OR `sales_channel_id` = :salesChannelId)';
            $parameters['salesChannelId'] = Uuid::fromHexToBytes($salesChannelId);
        }

        return $this->connection->fetchOne($sql . ' LIMIT 1', $parameters, ['active' => ArrayParameterType::STRING]) !== false;
    }

    public function start(string $id, int $total, \DateTimeImmutable $now): void
    {
        $this->connection->update(self::TABLE, ['status' => self::STATUS_RUNNING, 'total' => $total, 'started_at' => self::date($now)], ['id' => Uuid::fromHexToBytes($id)]);
    }

    public function advance(string $id, int $processed): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `processed` = `processed` + :processed WHERE `id` = :id',
            ['processed' => $processed, 'id' => Uuid::fromHexToBytes($id)],
        );
    }

    public function finish(string $id, ?string $error, \DateTimeImmutable $now): void
    {
        $this->connection->update(self::TABLE, [
            'status' => $error === null ? self::STATUS_DONE : self::STATUS_FAILED,
            'error' => $error === null ? null : mb_substr($error, 0, 1024),
            'finished_at' => self::date($now),
        ], ['id' => Uuid::fromHexToBytes($id)]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM `' . self::TABLE . '` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($id)]);

        return $row === false ? null : self::toArray($row);
    }

    /**
     * @return list<array<string, mixed>> latest runs of the connection, newest first
     */
    public function latest(string $connectionId, int $limit = 10): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM `' . self::TABLE . '` WHERE `connection_id` = :connectionId ORDER BY `created_at` DESC LIMIT ' . max(1, min(50, $limit)),
            ['connectionId' => Uuid::fromHexToBytes($connectionId)],
        );

        return array_map(self::toArray(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function toArray(array $row): array
    {
        $types = json_decode(self::toString($row['types']), true);

        return [
            'id' => Uuid::fromBytesToHex(self::toString($row['id'])),
            'connectionId' => Uuid::fromBytesToHex(self::toString($row['connection_id'])),
            'salesChannelId' => $row['sales_channel_id'] === null ? null : Uuid::fromBytesToHex(self::toString($row['sales_channel_id'])),
            'types' => \is_array($types) ? $types : [],
            'force' => (bool) $row['force'],
            'status' => $row['status'],
            'trigger' => $row['trigger'],
            'total' => self::toInt($row['total']),
            'processed' => self::toInt($row['processed']),
            'error' => $row['error'],
            'createdAt' => self::atom($row['created_at']),
            'startedAt' => self::atom($row['started_at']),
            'finishedAt' => self::atom($row['finished_at']),
        ];
    }

    private static function atom(mixed $value): ?string
    {
        return \is_string($value) ? (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format(\DATE_ATOM) : null;
    }

    private static function date(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    private static function toString(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
