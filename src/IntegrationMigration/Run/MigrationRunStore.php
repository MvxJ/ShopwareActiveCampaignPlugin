<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Run;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Plain SQL access to activecampaign_migration_run.
 */
final readonly class MigrationRunStore
{
    public const TABLE = 'activecampaign_migration_run';
    public const KEEP_DAYS = 30;

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param array<string, mixed> $detected
     * @param array<string, mixed> $options
     */
    public function create(string $connectionId, MigrationMode $mode, ?int $legacyConnectionId, array $detected, array $options, \DateTimeImmutable $now): MigrationRun
    {
        $id = Uuid::randomHex();
        $this->connection->insert(self::TABLE, [
            'id' => Uuid::fromHexToBytes($id),
            'connection_id' => Uuid::fromHexToBytes($connectionId),
            '`mode`' => $mode->value,
            'status' => MigrationStatus::DryRun->value,
            'phase' => MigrationPhase::Contacts->value,
            '`cursor`' => '{}',
            'counts' => '{}',
            'detected' => self::encode($detected),
            '`options`' => self::encode($options),
            'legacy_deep_data_connection_id' => $legacyConnectionId === null ? null : (string) $legacyConnectionId,
            'created_at' => self::date($now),
        ]);

        return $this->find($id) ?? throw new \LogicException('The migration run was not written.');
    }

    public function find(string $id): ?MigrationRun
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $row = $this->connection->fetchAssociative('SELECT * FROM `' . self::TABLE . '` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($id)]);

        return $row === false ? null : MigrationRun::fromRow($row);
    }

    /**
     * @return list<MigrationRun> newest first
     */
    public function latest(string $connectionId, int $limit = 10): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM `' . self::TABLE . '` WHERE `connection_id` = :connectionId ORDER BY `created_at` DESC LIMIT ' . max(1, min(50, $limit)),
            ['connectionId' => Uuid::fromHexToBytes($connectionId)],
        );

        return array_map(MigrationRun::fromRow(...), $rows);
    }

    public function findActive(string $connectionId): ?MigrationRun
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM `' . self::TABLE . '` WHERE `connection_id` = :connectionId AND `status` IN (:active) LIMIT 1',
            ['connectionId' => Uuid::fromHexToBytes($connectionId), 'active' => [MigrationStatus::DryRun->value, MigrationStatus::Applying->value]],
            ['active' => ArrayParameterType::STRING],
        );

        return $row === false ? null : MigrationRun::fromRow($row);
    }

    /**
     * Saves the position after a page (phase and cursor) and merges $counts into the counts.
     *
     * @param array<string, mixed> $cursor
     * @param array<string, mixed> $counts
     */
    public function advance(string $id, ?MigrationPhase $phase, array $cursor, array $counts, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `phase` = :phase, `cursor` = :cursor,
                `counts` = JSON_MERGE_PATCH(COALESCE(`counts`, \'{}\'), :counts), `updated_at` = :now WHERE `id` = :id',
            ['phase' => $phase?->value, 'cursor' => self::encode($cursor), 'counts' => self::encode($counts), 'now' => self::date($now), 'id' => Uuid::fromHexToBytes($id)],
        );
    }

    /**
     * @param array<string, mixed> $options merged into the options
     */
    public function transition(string $id, MigrationStatus $status, ?MigrationPhase $phase, \DateTimeImmutable $now, array $options = []): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = :status, `phase` = :phase, `cursor` = \'{}\', `error` = NULL,
                `options` = JSON_MERGE_PATCH(COALESCE(`options`, \'{}\'), :options),
                `reviewed_at` = IF(:status = :reviewed, :now, `reviewed_at`),
                `applied_at` = IF(:status = :done, :now, `applied_at`),
                `updated_at` = :now
             WHERE `id` = :id',
            [
                'status' => $status->value,
                'phase' => $phase?->value,
                'options' => self::encode($options),
                'reviewed' => MigrationStatus::Reviewed->value,
                'done' => MigrationStatus::Done->value,
                'now' => self::date($now),
                'id' => Uuid::fromHexToBytes($id),
            ],
        );
    }

    public function fail(string $id, string $error, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = :status, `error` = :error, `updated_at` = :now WHERE `id` = :id',
            ['status' => MigrationStatus::Failed->value, 'error' => mb_substr($error, 0, 1024), 'now' => self::date($now), 'id' => Uuid::fromHexToBytes($id)],
        );
    }

    /**
     * Deletes finished runs (and their report) older than KEEP_DAYS.
     */
    public function prune(\DateTimeImmutable $now): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM `' . self::TABLE . '` WHERE `status` NOT IN (:active) AND COALESCE(`updated_at`, `created_at`) < :before',
            ['active' => [MigrationStatus::DryRun->value, MigrationStatus::Applying->value], 'before' => self::date($now->modify('-' . self::KEEP_DAYS . ' days'))],
            ['active' => ArrayParameterType::STRING],
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function encode(array $data): string
    {
        return json_encode((object) $data, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION);
    }

    private static function date(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
