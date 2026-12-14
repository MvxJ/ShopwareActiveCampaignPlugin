<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Data;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Erasure\LocalDataEraserInterface;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataProviderInterface;

/**
 * Event log entries about the person's records. Messages and context are masked when written; the
 * entries are removed on erasure because they still link the records to errors and actions.
 */
final readonly class LogData implements LocalDataEraserInterface, SubjectDataProviderInterface
{
    private const TABLE = 'activecampaign_log';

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
        return 'logEntries';
    }

    public function erase(ErasureSubject $subject, \DateTimeImmutable $now): int
    {
        $where = SubjectQuery::where(['entity_id' => $subject->entityIds()]);

        return $where === null ? 0 : (int) $this->connection->executeStatement('DELETE FROM `' . self::TABLE . '` WHERE ' . $where[0], $where[1], $where[2]);
    }

    public function export(ErasureSubject $subject): array
    {
        $where = SubjectQuery::where(['entity_id' => $subject->entityIds()]);
        if ($where === null) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `level`, `category`, `code`, `message`, `entity_name`, LOWER(HEX(`entity_id`)) AS `entity_id`, `created_at`
             FROM `' . self::TABLE . '` WHERE ' . $where[0] . ' ORDER BY `created_at`',
            $where[1],
            $where[2],
        );

        return array_map(static fn (array $row): array => [
            'level' => $row['level'],
            'category' => $row['category'],
            'code' => $row['code'],
            'message' => $row['message'],
            'entity' => $row['entity_name'],
            'entityId' => $row['entity_id'],
            'createdAt' => SubjectQuery::date($row['created_at']),
        ], $rows);
    }
}
