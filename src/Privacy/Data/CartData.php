<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Data;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Erasure\LocalDataEraserInterface;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataProviderInterface;

/**
 * Abandoned cart snapshots of the person's customer accounts.
 */
final readonly class CartData implements LocalDataEraserInterface, SubjectDataProviderInterface
{
    private const TABLE = 'activecampaign_cart';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public static function tables(): array
    {
        return [self::TABLE];
    }

    public function key(): string
    {
        return 'carts';
    }

    public function erase(ErasureSubject $subject, \DateTimeImmutable $now): int
    {
        $where = SubjectQuery::where(['customer_id' => $subject->customerIds]);

        return $where === null ? 0 : (int) $this->connection->executeStatement('DELETE FROM `' . self::TABLE . '` WHERE ' . $where[0], $where[1], $where[2]);
    }

    public function export(ErasureSubject $subject): array
    {
        $where = SubjectQuery::where(['customer_id' => $subject->customerIds]);
        if ($where === null) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`connection_id`)) AS `connection_id`, `snapshot`, `status`, `remote_id`, `last_change_at`, `abandoned_at`, `sent_at`, `created_at`
             FROM `' . self::TABLE . '` WHERE ' . $where[0] . ' ORDER BY `created_at`',
            $where[1],
            $where[2],
        );

        return array_map(static fn (array $row): array => [
            'connectionId' => $row['connection_id'],
            'status' => $row['status'],
            'remoteId' => $row['remote_id'],
            'snapshot' => SubjectQuery::json($row['snapshot']),
            'lastChangeAt' => SubjectQuery::date($row['last_change_at']),
            'abandonedAt' => SubjectQuery::date($row['abandoned_at']),
            'sentAt' => SubjectQuery::date($row['sent_at']),
            'createdAt' => SubjectQuery::date($row['created_at']),
        ], $rows);
    }
}
