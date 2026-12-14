<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Data;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Erasure\LocalDataEraserInterface;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataProviderInterface;

/**
 * Sync state of the person's customers, newsletter recipients and orders (remote ids, references with
 * the e-mail address and list statuses, errors). Hashes are not exported.
 */
final readonly class SyncStateData implements LocalDataEraserInterface, SubjectDataProviderInterface
{
    private const TABLE = 'activecampaign_sync_state';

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
        return 'syncStates';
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
            'SELECT LOWER(HEX(`connection_id`)) AS `connection_id`, `entity_name`, LOWER(HEX(`entity_id`)) AS `entity_id`, `remote_type`, `remote_id`, `remote_refs`,
                    `status`, `last_error_code`, `synced_at`, `created_at`
             FROM `' . self::TABLE . '` WHERE ' . $where[0] . ' ORDER BY `created_at`',
            $where[1],
            $where[2],
        );

        return array_map(static fn (array $row): array => [
            'connectionId' => $row['connection_id'],
            'entity' => $row['entity_name'],
            'entityId' => $row['entity_id'],
            'remoteType' => $row['remote_type'],
            'remoteId' => $row['remote_id'],
            'remoteRefs' => SubjectQuery::json($row['remote_refs']),
            'status' => $row['status'],
            'lastErrorCode' => $row['last_error_code'],
            'syncedAt' => SubjectQuery::date($row['synced_at']),
            'createdAt' => SubjectQuery::date($row['created_at']),
        ], $rows);
    }
}
