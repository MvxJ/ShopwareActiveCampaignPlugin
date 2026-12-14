<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Report;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Reads the report snapshot for the administration. Never calls ActiveCampaign.
 */
final readonly class ReportReader
{
    public const MAX_ROWS = 1000;

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * Campaigns sent between $from and $to (inclusive), latest first.
     *
     * @return list<array<string, mixed>>
     */
    public function campaigns(string $connectionId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->rows(
            'SELECT `remote_id`, `name`, `status`, `parent_remote_id`, `sent_at`, `metrics` FROM `' . ReportSnapshotStore::TABLE . '`
             WHERE `connection_id` = :id AND `kind` = :kind AND `sent_at` >= :from AND `sent_at` < :to
             ORDER BY `sent_at` DESC LIMIT ' . self::MAX_ROWS,
            [
                'id' => Uuid::fromHexToBytes($connectionId),
                'kind' => ReportKind::Campaign->value,
                'from' => ReportSnapshotStore::date($from->setTime(0, 0)),
                'to' => ReportSnapshotStore::date($to->setTime(0, 0)->modify('+1 day')),
            ],
        );
    }

    /**
     * Automations, goals (with the name of their automation) or conversions, ordered by name.
     *
     * @return list<array<string, mixed>>
     */
    public function list(string $connectionId, ReportKind $kind): array
    {
        return $this->rows(
            'SELECT s.`remote_id`, s.`name`, s.`status`, s.`parent_remote_id`, s.`sent_at`, s.`metrics`, a.`name` AS `parent_name`
             FROM `' . ReportSnapshotStore::TABLE . '` s
             LEFT JOIN `' . ReportSnapshotStore::TABLE . '` a ON a.`connection_id` = s.`connection_id` AND a.`kind` = :automation
                AND a.`remote_id` = s.`parent_remote_id` AND a.`period` = \'\'
             WHERE s.`connection_id` = :id AND s.`kind` = :kind ORDER BY s.`name`, s.`remote_id` LIMIT ' . self::MAX_ROWS,
            ['id' => Uuid::fromHexToBytes($connectionId), 'kind' => $kind->value, 'automation' => ReportKind::Automation->value],
        );
    }

    /**
     * Names of the campaigns of the snapshot by id.
     *
     * @param list<string> $ids
     *
     * @return array<string, string>
     */
    public function campaignNames(string $connectionId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $names = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT `remote_id`, `name` FROM `' . ReportSnapshotStore::TABLE . '` WHERE `connection_id` = :id AND `kind` = :kind AND `remote_id` IN (:ids)',
            ['id' => Uuid::fromHexToBytes($connectionId), 'kind' => ReportKind::Campaign->value, 'ids' => $ids],
            ['ids' => ArrayParameterType::STRING],
        ) as $row) {
            $names[ReportValue::text($row['remote_id'])] = ReportValue::text($row['name']);
        }

        return $names;
    }

    /**
     * E-commerce revenue recorded in ActiveCampaign: period => list of totals per currency (minor units).
     *
     * @return array<string, list<array{currency: string, revenue: int, orders: int, customers: int}>>
     */
    public function revenue(string $connectionId): array
    {
        $revenue = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT `period`, `metrics` FROM `' . ReportSnapshotStore::TABLE . '` WHERE `connection_id` = ? AND `kind` = ? ORDER BY `remote_id`',
            [Uuid::fromHexToBytes($connectionId), ReportKind::Revenue->value],
        ) as $row) {
            $metrics = self::metrics($row['metrics']);
            $revenue[ReportValue::text($row['period'])][] = [
                'currency' => ReportValue::text(($metrics['currency'] ?? '')),
                'revenue' => ReportValue::int(($metrics['revenue'] ?? 0)),
                'orders' => ReportValue::int(($metrics['orders'] ?? 0)),
                'customers' => ReportValue::int(($metrics['customers'] ?? 0)),
            ];
        }

        return $revenue;
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, array $parameters): array
    {
        return array_map(static fn (array $row): array => [
            'id' => ReportValue::text($row['remote_id']),
            'name' => $row['name'],
            'status' => $row['status'],
            'parentId' => $row['parent_remote_id'],
            'parentName' => $row['parent_name'] ?? null,
            'sentAt' => ReportSnapshotStore::atom($row['sent_at']),
        ] + self::metrics($row['metrics']), $this->connection->fetchAllAssociative($sql, $parameters));
    }

    /**
     * @return array<string, int|string>
     */
    private static function metrics(mixed $value): array
    {
        $decoded = \is_string($value) ? json_decode($value, true) : null;

        $metrics = [];
        foreach (\is_array($decoded) ? $decoded : [] as $key => $metric) {
            if (\is_string($key) && (\is_int($metric) || \is_string($metric))) {
                $metrics[$key] = $metric;
            }
        }

        return $metrics;
    }
}
