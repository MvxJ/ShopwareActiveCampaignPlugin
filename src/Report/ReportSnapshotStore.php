<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Report;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Plain SQL access to the report snapshot (activecampaign_report_snapshot) and the refresh state
 * (activecampaign_report_state). All dates are UTC.
 */
final readonly class ReportSnapshotStore
{
    public const TABLE = 'activecampaign_report_snapshot';
    public const STATE_TABLE = 'activecampaign_report_state';
    /** state row of the whole run (queued, last run, skip reason) */
    public const RUN = 'run';

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * Replaces every row of the kind in one transaction and marks the kind ok.
     *
     * @param list<ReportRow> $rows
     */
    public function replace(string $connectionId, ReportKind $kind, array $rows, \DateTimeImmutable $now): void
    {
        $id = Uuid::fromHexToBytes($connectionId);
        $fetchedAt = self::date($now);

        $this->connection->transactional(function (Connection $connection) use ($id, $kind, $rows, $fetchedAt, $connectionId, $now): void {
            $connection->executeStatement('DELETE FROM `' . self::TABLE . '` WHERE `connection_id` = ? AND `kind` = ?', [$id, $kind->value]);
            foreach ($rows as $row) {
                $connection->executeStatement(
                    'INSERT INTO `' . self::TABLE . '` (`connection_id`, `kind`, `remote_id`, `period`, `name`, `status`, `parent_remote_id`, `sent_at`, `metrics`, `fetched_at`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `status` = VALUES(`status`), `metrics` = VALUES(`metrics`)',
                    [
                        $id,
                        $kind->value,
                        mb_substr($row->remoteId, 0, 64),
                        $row->period,
                        $row->name === null ? null : mb_substr($row->name, 0, 255),
                        $row->status === null ? null : mb_substr($row->status, 0, 32),
                        $row->parentId,
                        $row->sentAt === null ? null : self::date($row->sentAt),
                        json_encode($row->metrics, \JSON_THROW_ON_ERROR),
                        $fetchedAt,
                    ],
                );
            }
            $this->setState($connectionId, $kind->value, ReportStatus::Ok, null, $now, $connection);
        });
    }

    /**
     * Records the state of a kind (or of the run). The fetch time only changes on success.
     */
    public function setState(string $connectionId, string $kind, ReportStatus $status, ?string $message, \DateTimeImmutable $now, ?Connection $connection = null): void
    {
        ($connection ?? $this->connection)->executeStatement(
            'INSERT INTO `' . self::STATE_TABLE . '` (`connection_id`, `kind`, `status`, `message`, `fetched_at`, `updated_at`) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE `status` = VALUES(`status`), `message` = VALUES(`message`),
                `fetched_at` = COALESCE(VALUES(`fetched_at`), `fetched_at`), `updated_at` = VALUES(`updated_at`)',
            [
                Uuid::fromHexToBytes($connectionId),
                $kind,
                $status->value,
                $message === null ? null : mb_substr($message, 0, 255),
                $status === ReportStatus::Ok ? self::date($now) : null,
                self::date($now),
            ],
        );
    }

    /**
     * @return array<string, array{status: string, message: ?string, fetchedAt: ?string, updatedAt: ?string}> by kind
     */
    public function states(string $connectionId): array
    {
        $states = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT `kind`, `status`, `message`, `fetched_at`, `updated_at` FROM `' . self::STATE_TABLE . '` WHERE `connection_id` = ?',
            [Uuid::fromHexToBytes($connectionId)],
        ) as $row) {
            $states[ReportValue::text($row['kind'])] = [
                'status' => ReportValue::text($row['status']),
                'message' => \is_string($row['message']) ? $row['message'] : null,
                'fetchedAt' => self::atom($row['fetched_at']),
                'updatedAt' => self::atom($row['updated_at']),
            ];
        }

        return $states;
    }

    public static function date(\DateTimeInterface $date): string
    {
        return \DateTimeImmutable::createFromInterface($date)->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    public static function atom(mixed $value): ?string
    {
        return \is_string($value) ? (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format(\DATE_ATOM) : null;
    }
}
