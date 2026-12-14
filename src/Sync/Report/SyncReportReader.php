<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Report;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Sync progress of one connection and remote type for the administration: rows per status, bulk
 * batches still being processed and the failed rows with the record's e-mail address (customers and
 * newsletter recipients).
 */
final readonly class SyncReportReader
{
    public const MAX_LIMIT = 100;

    public function __construct(
        private Connection $connection,
        private Redactor $redactor,
    ) {
    }

    /**
     * @return array{counts: array<string, int>, failedTotal: int, failed: list<array<string, mixed>>}
     */
    public function report(string $connectionId, RemoteType $remoteType, int $page, int $limit): array
    {
        $parameters = ['connectionId' => Uuid::fromHexToBytes($connectionId), 'remoteType' => $remoteType->value];

        $counts = array_fill_keys(array_map(static fn (SyncStatus $status): string => $status->value, SyncStatus::cases()), 0);
        $rows = $this->connection->fetchAllKeyValue(
            'SELECT `status`, COUNT(*) FROM `activecampaign_sync_state`
             WHERE `connection_id` = :connectionId AND `remote_type` = :remoteType GROUP BY `status`',
            $parameters,
        );
        foreach ($rows as $status => $count) {
            $counts[(string) $status] = is_numeric($count) ? (int) $count : 0;
        }

        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $offset = (max(1, $page) - 1) * $limit;
        $failed = $this->connection->fetchAllAssociative(
            'SELECT s.`entity_name`, LOWER(HEX(s.`entity_id`)) AS `entity_id`, s.`last_error_code`, s.`last_error`, s.`attempts`,
                    s.`next_attempt_at`, s.`updated_at`, COALESCE(c.`email`, nr.`email`) AS `email`
             FROM `activecampaign_sync_state` s
             LEFT JOIN `customer` c ON c.`id` = s.`customer_id`
             LEFT JOIN `newsletter_recipient` nr ON nr.`id` = s.`newsletter_recipient_id`
             WHERE s.`connection_id` = :connectionId AND s.`remote_type` = :remoteType AND s.`status` = :failed
             ORDER BY s.`updated_at` DESC, s.`id`
             LIMIT ' . $limit . ' OFFSET ' . $offset,
            $parameters + ['failed' => SyncStatus::Failed->value],
        );

        return [
            'counts' => $counts,
            'failedTotal' => $counts[SyncStatus::Failed->value],
            'failed' => array_map(fn (array $row): array => [
                'entity' => $row['entity_name'],
                'entityId' => $row['entity_id'],
                'email' => $row['email'],
                'errorCode' => $row['last_error_code'],
                'error' => \is_string($row['last_error']) ? $this->redactor->redactString($row['last_error']) : null,
                'attempts' => is_numeric($row['attempts']) ? (int) $row['attempts'] : 0,
                'givenUp' => $row['next_attempt_at'] === null,
                'updatedAt' => $row['updated_at'],
            ], $failed),
        ];
    }
}
