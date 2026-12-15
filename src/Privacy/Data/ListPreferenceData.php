<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Data;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Erasure\LocalDataEraserInterface;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataProviderInterface;

/**
 * List preferences of a person (address, customer): topic choices with source, consent text and IP
 * hash.
 */
final readonly class ListPreferenceData implements LocalDataEraserInterface, SubjectDataProviderInterface
{
    private const TABLE = 'activecampaign_list_preference';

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
        return 'listPreferences';
    }

    public function erase(ErasureSubject $subject, \DateTimeImmutable $now): int
    {
        $where = $this->where($subject);

        return $where === null ? 0 : (int) $this->connection->executeStatement('DELETE FROM `' . self::TABLE . '` WHERE ' . $where[0], $where[1]);
    }

    public function export(ErasureSubject $subject): array
    {
        $where = $this->where($subject);
        if ($where === null) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`connection_id`)) AS `connection_id`, LOWER(HEX(`sales_channel_id`)) AS `sales_channel_id`, `email`, `list_id`, `status`,
                    `source`, `consent_text`, `ip_hash`, `created_at`, `updated_at`
             FROM `' . self::TABLE . '` WHERE ' . $where[0] . ' ORDER BY `created_at`',
            $where[1],
        );

        return array_map(static fn (array $row): array => [
            'connectionId' => $row['connection_id'],
            'salesChannelId' => $row['sales_channel_id'],
            'email' => $row['email'],
            'listId' => $row['list_id'],
            'status' => $row['status'],
            'source' => $row['source'],
            'consentText' => $row['consent_text'],
            'ipHash' => $row['ip_hash'],
            'createdAt' => SubjectQuery::date($row['created_at']),
            'updatedAt' => SubjectQuery::date($row['updated_at']),
        ], $rows);
    }

    /**
     * @return array{0: string, 1: array<string, string>}|null
     */
    private function where(ErasureSubject $subject): ?array
    {
        return SubjectQuery::where(['customer_id' => $subject->customerIds], ['email' => $subject->emails]);
    }
}
