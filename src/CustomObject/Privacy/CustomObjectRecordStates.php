<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Privacy;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\CustomObject\Delete\DeleteCustomObjectRecordsMessage;
use Mvx\ActiveCampaign\Privacy\Data\SubjectQuery;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Erasure\LocalDataEraserInterface;
use Mvx\ActiveCampaign\Privacy\Erasure\RemoteErasureStepInterface;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataProviderInterface;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Custom object records of a person (wishlist items and reviews of their customer accounts):
 *
 *  - "forget me" deletes the records in ActiveCampaign in the delete and anonymize modes (reviews
 *    hold free text, an anonymised record would still describe the person); keep sends nothing;
 *  - their sync state rows are erased locally and exported.
 *
 * The Shopware wishlists and reviews stay; ErasureGuard keeps them out of ActiveCampaign afterwards.
 */
final readonly class CustomObjectRecordStates implements RemoteErasureStepInterface, LocalDataEraserInterface, SubjectDataProviderInterface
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
        return 'customObjectRecords';
    }

    public function messages(string $connectionId, ErasureSubject $subject, ContactDeleteMode $mode): array
    {
        if ($mode === ContactDeleteMode::Keep) {
            return [];
        }
        $externalIds = [];
        foreach ($this->rows($subject, $connectionId) as $row) {
            $refs = SubjectQuery::json($row['remote_refs']);
            $schemaId = \is_array($refs) ? ($refs['schemaId'] ?? null) : null;
            if ($row['remote_id'] !== null && \is_string($schemaId) && $schemaId !== '' && \is_string($row['entity_id'])) {
                $externalIds[$connectionId][$schemaId][] = $row['entity_id'];
            }
        }

        return DeleteCustomObjectRecordsMessage::chunked($externalIds);
    }

    public function erase(ErasureSubject $subject, \DateTimeImmutable $now): int
    {
        $ids = array_values(array_filter(array_map(static fn (array $row): mixed => $row['id'], $this->rows($subject)), \is_string(...)));
        if ($ids === []) {
            return 0;
        }

        return (int) $this->connection->executeStatement(
            'DELETE FROM `' . self::TABLE . '` WHERE `id` IN (:ids)',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::BINARY],
        );
    }

    public function export(ErasureSubject $subject): array
    {
        return array_map(static fn (array $row): array => [
            'connectionId' => \is_string($row['connection_id']) ? Uuid::fromBytesToHex($row['connection_id']) : null,
            'entity' => $row['entity_name'],
            'entityId' => $row['entity_id'],
            'remoteId' => $row['remote_id'],
            'remoteRefs' => SubjectQuery::json($row['remote_refs']),
            'status' => $row['status'],
            'syncedAt' => SubjectQuery::date($row['synced_at']),
        ], $this->rows($subject));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(ErasureSubject $subject, ?string $connectionId = null): array
    {
        if ($subject->customerIds === []) {
            return [];
        }
        $sql = 'SELECT s.`id`, s.`connection_id`, s.`entity_name`, LOWER(HEX(s.`entity_id`)) AS `entity_id`, s.`remote_id`, s.`remote_refs`, s.`status`, s.`synced_at`
            FROM `' . self::TABLE . '` s
            WHERE s.`remote_type` = :type AND (
                s.`customer_wishlist_product_id` IN (
                    SELECT wp.`id` FROM `customer_wishlist_product` wp INNER JOIN `customer_wishlist` w ON w.`id` = wp.`customer_wishlist_id`
                    WHERE w.`customer_id` IN (:customers))
                OR s.`product_review_id` IN (SELECT r.`id` FROM `product_review` r WHERE r.`customer_id` IN (:customers)))';
        $parameters = ['type' => RemoteType::CustomObjectRecord->value, 'customers' => Uuid::fromHexToBytesList($subject->customerIds)];
        if ($connectionId !== null) {
            $sql .= ' AND s.`connection_id` = :connection';
            $parameters['connection'] = Uuid::fromHexToBytes($connectionId);
        }

        return $this->connection->fetchAllAssociative($sql . ' ORDER BY s.`created_at`', $parameters, ['customers' => ArrayParameterType::BINARY]);
    }
}
