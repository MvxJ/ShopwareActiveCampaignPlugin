<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Run;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Plain SQL access to activecampaign_migration_item (the dry run report). Writes are upserts by run,
 * kind and reference, so a page processed twice changes nothing.
 */
final readonly class MigrationItemStore
{
    public const TABLE = 'activecampaign_migration_item';

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param list<MigrationItem> $items
     */
    public function save(string $runId, array $items, \DateTimeImmutable $now): void
    {
        foreach (array_chunk($items, 200) as $chunk) {
            $placeholders = [];
            $parameters = [];
            foreach ($chunk as $item) {
                $placeholders[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
                array_push(
                    $parameters,
                    Uuid::randomBytes(),
                    Uuid::fromHexToBytes($runId),
                    $item->kind,
                    $item->outcome,
                    mb_substr($item->refKey, 0, 255),
                    $item->email === null ? null : mb_substr($item->email, 0, 255),
                    $item->shopwareEntityId === null ? null : Uuid::fromHexToBytes($item->shopwareEntityId),
                    $item->orderNumber === null ? null : mb_substr($item->orderNumber, 0, 64),
                    $item->remoteId,
                    json_encode((object) $item->detail, \JSON_THROW_ON_ERROR),
                    $now->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                );
            }
            $this->connection->executeStatement(
                'INSERT INTO `' . self::TABLE . '` (`id`, `run_id`, `kind`, `outcome`, `ref_key`, `email`, `shopware_entity_id`, `order_number`, `remote_id`, `detail`, `created_at`)
                 VALUES ' . implode(', ', $placeholders) . '
                 ON DUPLICATE KEY UPDATE `outcome` = VALUES(`outcome`), `email` = VALUES(`email`), `shopware_entity_id` = VALUES(`shopware_entity_id`),
                    `order_number` = VALUES(`order_number`), `remote_id` = VALUES(`remote_id`), `detail` = VALUES(`detail`)',
                $parameters,
            );
        }
    }

    /**
     * Marks matched contacts of the run as conflicts (by e-mail address).
     *
     * @param list<string> $emails
     *
     * @return int lines changed
     */
    public function markConflicts(string $runId, string $kind, array $emails, string $reason): int
    {
        if ($emails === []) {
            return 0;
        }

        return (int) $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `outcome` = :conflict, `detail` = JSON_SET(COALESCE(`detail`, \'{}\'), \'$.reason\', :reason)
             WHERE `run_id` = :runId AND `kind` = :kind AND `outcome` = :matched AND `email` IN (:emails)',
            ['conflict' => MigrationItem::CONFLICT, 'reason' => $reason, 'runId' => Uuid::fromHexToBytes($runId), 'kind' => $kind, 'matched' => MigrationItem::MATCHED, 'emails' => $emails],
            ['emails' => ArrayParameterType::STRING],
        );
    }

    /**
     * @return array<string, array<string, int>> kind => outcome => number of lines
     */
    public function counts(string $runId): array
    {
        $counts = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT `kind`, `outcome`, COUNT(*) AS `count` FROM `' . self::TABLE . '` WHERE `run_id` = :runId GROUP BY `kind`, `outcome`',
            ['runId' => Uuid::fromHexToBytes($runId)],
        ) as $row) {
            $counts[RowValue::string($row['kind'])][RowValue::string($row['outcome'])] = is_numeric($row['count']) ? (int) $row['count'] : 0;
        }

        return $counts;
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function page(string $runId, ?string $kind, ?string $outcome, int $limit, int $offset): array
    {
        [$where, $parameters] = self::filter($runId, $kind, $outcome);
        $total = $this->connection->fetchOne('SELECT COUNT(*) FROM `' . self::TABLE . '` WHERE ' . $where, $parameters);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM `' . self::TABLE . '` WHERE ' . $where . ' ORDER BY `kind`, `outcome`, `ref_key` LIMIT ' . max(1, min(500, $limit)) . ' OFFSET ' . max(0, $offset),
            $parameters,
        );

        return ['items' => array_map(self::toArray(...), $rows), 'total' => is_numeric($total) ? (int) $total : 0];
    }

    /**
     * Every line of the run in a stable order, read in chunks (export).
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function iterate(string $runId, ?string $kind = null, ?string $outcome = null): \Generator
    {
        [$where, $parameters] = self::filter($runId, $kind, $outcome);
        $lastId = '';
        do {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT * FROM `' . self::TABLE . '` WHERE ' . $where . ' AND `id` > :lastId ORDER BY `id` LIMIT 500',
                $parameters + ['lastId' => $lastId],
            );
            foreach ($rows as $row) {
                $lastId = \is_string($row['id']) ? $row['id'] : $lastId;
                yield self::toArray($row);
            }
        } while (\count($rows) === 500);
    }

    /**
     * Matched lines after $afterId (hex, keyset) of the kinds, for the apply.
     *
     * @param list<string> $kinds
     *
     * @return list<array<string, mixed>>
     */
    public function matchedAfter(string $runId, array $kinds, string $afterId, int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM `' . self::TABLE . '` WHERE `run_id` = :runId AND `outcome` = :matched AND `kind` IN (:kinds) AND `id` > :afterId
             ORDER BY `id` LIMIT ' . max(1, $limit),
            ['runId' => Uuid::fromHexToBytes($runId), 'matched' => MigrationItem::MATCHED, 'kinds' => $kinds, 'afterId' => $afterId === '' ? '' : Uuid::fromHexToBytes($afterId)],
            ['kinds' => ArrayParameterType::STRING],
        );

        return array_map(self::toArray(...), $rows);
    }

    /**
     * @param list<string> $emails normalised
     *
     * @return int deleted lines
     */
    public function deleteByEmails(array $emails): int
    {
        if ($emails === []) {
            return 0;
        }

        return (int) $this->connection->executeStatement(
            'DELETE FROM `' . self::TABLE . '` WHERE `email` IN (:emails)',
            ['emails' => $emails],
            ['emails' => ArrayParameterType::STRING],
        );
    }

    /**
     * @param list<string> $emails normalised
     *
     * @return list<array<string, mixed>>
     */
    public function findByEmails(array $emails): array
    {
        if ($emails === []) {
            return [];
        }

        return array_map(self::toArray(...), $this->connection->fetchAllAssociative(
            'SELECT * FROM `' . self::TABLE . '` WHERE `email` IN (:emails) ORDER BY `created_at`',
            ['emails' => $emails],
            ['emails' => ArrayParameterType::STRING],
        ));
    }

    /**
     * @return array{string, array<string, mixed>}
     */
    private static function filter(string $runId, ?string $kind, ?string $outcome): array
    {
        $where = '`run_id` = :runId';
        $parameters = ['runId' => Uuid::fromHexToBytes($runId)];
        if ($kind !== null) {
            $where .= ' AND `kind` = :kind';
            $parameters['kind'] = $kind;
        }
        if ($outcome !== null) {
            $where .= ' AND `outcome` = :outcome';
            $parameters['outcome'] = $outcome;
        }

        return [$where, $parameters];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function toArray(array $row): array
    {
        $detail = \is_string($row['detail']) ? json_decode($row['detail'], true) : null;

        return [
            'id' => \is_string($row['id']) ? Uuid::fromBytesToHex($row['id']) : null,
            'runId' => \is_string($row['run_id']) ? Uuid::fromBytesToHex($row['run_id']) : null,
            'kind' => $row['kind'],
            'outcome' => $row['outcome'],
            'refKey' => $row['ref_key'],
            'email' => $row['email'],
            'shopwareEntityId' => \is_string($row['shopware_entity_id']) ? Uuid::fromBytesToHex($row['shopware_entity_id']) : null,
            'orderNumber' => $row['order_number'],
            'remoteId' => $row['remote_id'],
            'detail' => \is_array($detail) ? $detail : [],
        ];
    }
}
