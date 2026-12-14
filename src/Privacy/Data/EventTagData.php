<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Data;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Erasure\LocalDataEraserInterface;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataProviderInterface;

/**
 * Event tags of the person's contacts (which business events happened when).
 */
final readonly class EventTagData implements LocalDataEraserInterface, SubjectDataProviderInterface
{
    private const TABLE = 'activecampaign_contact_event_tag';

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
        return 'eventTags';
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
            'SELECT LOWER(HEX(`connection_id`)) AS `connection_id`, `entity_name`, LOWER(HEX(`entity_id`)) AS `entity_id`, `tag_key`, `occurred_at`
             FROM `' . self::TABLE . '` WHERE ' . $where[0] . ' ORDER BY `occurred_at`',
            $where[1],
            $where[2],
        );

        return array_map(static fn (array $row): array => [
            'connectionId' => $row['connection_id'],
            'entity' => $row['entity_name'],
            'entityId' => $row['entity_id'],
            'tag' => $row['tag_key'],
            'occurredAt' => SubjectQuery::date($row['occurred_at']),
        ], $rows);
    }

    /**
     * @return array{0: string, 1: array<string, list<string>>, 2: array<string, \Doctrine\DBAL\ArrayParameterType>}|null
     */
    private function where(ErasureSubject $subject): ?array
    {
        return SubjectQuery::where([
            'customer_id' => $subject->customerIds,
            'newsletter_recipient_id' => $subject->recipientIds,
            'entity_id' => $subject->entityIds(),
        ]);
    }
}
