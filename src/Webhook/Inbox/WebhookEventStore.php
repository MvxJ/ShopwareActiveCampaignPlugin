<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Inbox;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Inbox of received webhook deliveries (plain SQL). A delivery is committed before the endpoint
 * answers; the unique (connection, dedupe hash) key makes a repeated delivery a no-op. Dates are UTC.
 */
final readonly class WebhookEventStore
{
    public const TABLE = 'activecampaign_webhook_event';
    public const KEEP_DONE_DAYS = 7;
    public const KEEP_FAILED_DAYS = 30;

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param array<mixed>      $data       form data of the delivery
     * @param array<mixed>|null $dedupeData data that identifies a repeated delivery (default: $data)
     *
     * @return string|null id of the new row, null for a repeated delivery
     */
    public function insert(string $connectionId, WebhookPayload $payload, array $data, \DateTimeImmutable $now, ?array $dedupeData = null): ?string
    {
        $id = Uuid::randomHex();
        $inserted = $this->connection->executeStatement(
            'INSERT IGNORE INTO `' . self::TABLE . '`
                (`id`, `connection_id`, `dedupe_hash`, `type`, `source`, `occurred_at`, `payload`, `status`, `received_at`)
             VALUES (:id, :connectionId, :hash, :type, :source, :occurredAt, :payload, :status, :now)',
            [
                'id' => Uuid::fromHexToBytes($id),
                'connectionId' => Uuid::fromHexToBytes($connectionId),
                'hash' => DedupeHasher::hash($dedupeData ?? $data),
                'type' => mb_substr($payload->type, 0, 64),
                'source' => $payload->source === null ? null : mb_substr($payload->source, 0, 32),
                'occurredAt' => $payload->occurredAt === null ? null : self::date($payload->occurredAt),
                'payload' => json_encode($data, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE),
                'status' => WebhookEventStatus::Received->value,
                'now' => self::date($now),
            ],
        );

        return $inserted > 0 ? $id : null;
    }

    public function find(string $id): ?WebhookEventRecord
    {
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`connection_id`)) AS `connection_id`, `type`, `status`, `payload`
             FROM `' . self::TABLE . '` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes($id)],
        );
        if ($row === false) {
            return null;
        }
        $payload = \is_string($row['payload']) ? json_decode($row['payload'], true) : null;

        return new WebhookEventRecord(
            self::str($row['id']),
            self::str($row['connection_id']),
            self::str($row['type']),
            WebhookEventStatus::tryFrom(self::str($row['status'])) ?? WebhookEventStatus::Failed,
            \is_array($payload) ? $payload : [],
        );
    }

    /**
     * Finishes a received event; returns false when another worker finished it first.
     */
    public function finish(string $id, WebhookEventStatus $status, ?string $error, \DateTimeImmutable $now): bool
    {
        return $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = :status, `error` = :error, `processed_at` = :now
             WHERE `id` = :id AND `status` = :received',
            [
                'status' => $status->value,
                'error' => $error === null ? null : mb_substr($error, 0, 255),
                'now' => self::date($now),
                'id' => Uuid::fromHexToBytes($id),
                'received' => WebhookEventStatus::Received->value,
            ],
        ) > 0;
    }

    /**
     * Received events older than $before whose message was lost.
     *
     * @return list<array{id: string, connectionId: string}>
     */
    public function findStaleReceived(\DateTimeImmutable $before, int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`connection_id`)) AS `connection_id` FROM `' . self::TABLE . '`
             WHERE `status` = :received AND `received_at` < :before ORDER BY `received_at` LIMIT ' . max(1, $limit),
            ['received' => WebhookEventStatus::Received->value, 'before' => self::date($before)],
        );

        return array_map(static fn (array $row): array => ['id' => self::str($row['id']), 'connectionId' => self::str($row['connection_id'])], $rows);
    }

    /**
     * Deletes finished events: processed and ignored after 7 days, failed after $failedDays (personal data).
     */
    public function prune(\DateTimeImmutable $now, int $failedDays = self::KEEP_FAILED_DAYS): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM `' . self::TABLE . '`
             WHERE (`status` IN (:processed, :ignored) AND `received_at` < :done)
                OR (`status` = :failed AND `received_at` < :failedBefore)',
            [
                'processed' => WebhookEventStatus::Processed->value,
                'ignored' => WebhookEventStatus::Ignored->value,
                'failed' => WebhookEventStatus::Failed->value,
                'done' => self::date($now->modify('-' . self::KEEP_DONE_DAYS . ' days')),
                'failedBefore' => self::date($now->modify('-' . max(1, $failedDays) . ' days')),
            ],
        );
    }

    /**
     * @return array<string, int> number of events per status received since $since
     */
    public function countByStatus(string $connectionId, \DateTimeImmutable $since): array
    {
        $counts = array_fill_keys(array_map(static fn (WebhookEventStatus $status): string => $status->value, WebhookEventStatus::cases()), 0);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `status`, COUNT(*) AS `count` FROM `' . self::TABLE . '`
             WHERE `connection_id` = :connectionId AND `received_at` >= :since GROUP BY `status`',
            ['connectionId' => Uuid::fromHexToBytes($connectionId), 'since' => self::date($since)],
        );
        foreach ($rows as $row) {
            $counts[self::str($row['status'])] = is_numeric($row['count']) ? (int) $row['count'] : 0;
        }

        return $counts;
    }

    private static function date(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    private static function str(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
