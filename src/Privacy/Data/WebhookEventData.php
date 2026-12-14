<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Data;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Erasure\LocalDataEraserInterface;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataProviderInterface;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookEventStore;

/**
 * Webhook inbox rows whose payload contains one of the person's addresses.
 */
final readonly class WebhookEventData implements LocalDataEraserInterface, SubjectDataProviderInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public static function tables(): array
    {
        return [WebhookEventStore::TABLE];
    }

    public function key(): string
    {
        return 'webhookEvents';
    }

    public function erase(ErasureSubject $subject, \DateTimeImmutable $now): int
    {
        $deleted = 0;
        foreach ($subject->emails as $email) {
            $deleted += (int) $this->connection->executeStatement(
                'DELETE FROM `' . WebhookEventStore::TABLE . '` WHERE LOWER(CAST(`payload` AS CHAR)) LIKE :pattern',
                ['pattern' => self::pattern($email)],
            );
        }

        return $deleted;
    }

    public function export(ErasureSubject $subject): array
    {
        $result = [];
        foreach ($subject->emails as $email) {
            foreach ($this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(`connection_id`)) AS `connection_id`, `type`, `source`, `occurred_at`, `payload`, `status`, `received_at`
                 FROM `' . WebhookEventStore::TABLE . '` WHERE LOWER(CAST(`payload` AS CHAR)) LIKE :pattern ORDER BY `received_at`',
                ['pattern' => self::pattern($email)],
            ) as $row) {
                $result[] = [
                    'connectionId' => $row['connection_id'],
                    'type' => $row['type'],
                    'source' => $row['source'],
                    'status' => $row['status'],
                    'payload' => SubjectQuery::json($row['payload']),
                    'occurredAt' => SubjectQuery::date($row['occurred_at']),
                    'receivedAt' => SubjectQuery::date($row['received_at']),
                ];
            }
        }

        return $result;
    }

    private static function pattern(string $email): string
    {
        // JSON escapes "/" only; LIKE wildcards in the address are escaped
        return '%' . addcslashes(mb_strtolower($email), '%_\\') . '%';
    }
}
