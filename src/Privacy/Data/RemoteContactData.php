<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Data;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Erasure\LocalDataEraserInterface;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataProviderInterface;

/**
 * Local copy of the ActiveCampaign contact (webhooks, Rule Builder data): address, tags, list
 * statuses, bounces and scores.
 */
final readonly class RemoteContactData implements LocalDataEraserInterface, SubjectDataProviderInterface
{
    private const TABLE = 'activecampaign_remote_contact';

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
        return 'remoteContacts';
    }

    public function erase(ErasureSubject $subject, \DateTimeImmutable $now): int
    {
        $where = $this->where($subject);

        return $where === null ? 0 : (int) $this->connection->executeStatement('DELETE FROM `' . self::TABLE . '` WHERE ' . $where[0], $where[1], $where[2]);
    }

    public function export(ErasureSubject $subject): array
    {
        $where = $this->where($subject);
        if ($where === null) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`connection_id`)) AS `connection_id`, `remote_id`, `email`, `tags`, `list_statuses`, `bounce_type`, `bounced_at`, `last_event_at`
             FROM `' . self::TABLE . '` WHERE ' . $where[0],
            $where[1],
            $where[2],
        );

        return array_map(static fn (array $row): array => [
            'connectionId' => $row['connection_id'],
            'remoteId' => $row['remote_id'],
            'email' => $row['email'],
            'tags' => SubjectQuery::json($row['tags']),
            'listStatuses' => SubjectQuery::json($row['list_statuses']),
            'bounceType' => $row['bounce_type'],
            'bouncedAt' => SubjectQuery::date($row['bounced_at']),
            'lastEventAt' => SubjectQuery::date($row['last_event_at']),
        ], $rows);
    }

    /**
     * @return array{0: string, 1: array<string, list<string>>, 2: array<string, \Doctrine\DBAL\ArrayParameterType>}|null
     */
    private function where(ErasureSubject $subject): ?array
    {
        return SubjectQuery::where(
            ['customer_id' => $subject->customerIds, 'newsletter_recipient_id' => $subject->recipientIds],
            ['email' => $subject->emails],
        );
    }
}
