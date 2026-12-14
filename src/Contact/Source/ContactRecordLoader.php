<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Source;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Loads contact records with one query per call (customers with their default billing address and
 * newsletter status, or newsletter recipients with the "has a customer account" flag).
 */
final readonly class ContactRecordLoader
{
    private const CUSTOMERS = 'SELECT LOWER(HEX(c.`id`)) AS `id`, LOWER(HEX(c.`sales_channel_id`)) AS `channel`, c.`email`,
            c.`first_name`, c.`last_name`, a.`phone_number` AS `phone`, LOWER(HEX(c.`language_id`)) AS `language`,
            LOWER(HEX(c.`customer_group_id`)) AS `customer_group`, c.`guest`,
            (SELECT nr.`status` FROM `newsletter_recipient` nr
                WHERE nr.`email` = c.`email` AND nr.`sales_channel_id` = c.`sales_channel_id`
                ORDER BY nr.`updated_at` DESC, nr.`created_at` DESC LIMIT 1) AS `newsletter`,
            0 AS `owned`
        FROM `customer` c
        LEFT JOIN `customer_address` a ON a.`id` = c.`default_billing_address_id`
        WHERE c.`id` IN (:ids)';

    private const RECIPIENTS = 'SELECT LOWER(HEX(nr.`id`)) AS `id`, LOWER(HEX(nr.`sales_channel_id`)) AS `channel`, nr.`email`,
            nr.`first_name`, nr.`last_name`, NULL AS `phone`, LOWER(HEX(nr.`language_id`)) AS `language`,
            NULL AS `customer_group`, 0 AS `guest`, nr.`status` AS `newsletter`,
            EXISTS (SELECT 1 FROM `customer` c
                WHERE c.`email` = nr.`email` AND c.`sales_channel_id` = nr.`sales_channel_id` AND c.`guest` = 0) AS `owned`
        FROM `newsletter_recipient` nr
        WHERE nr.`id` IN (:ids)';

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param list<string> $entityIds
     *
     * @return array<string, ContactRecord> keyed by entity id; missing records are absent
     */
    public function load(SyncEntity $entity, array $entityIds): array
    {
        if ($entityIds === []) {
            return [];
        }

        $sql = match ($entity) {
            SyncEntity::Customer => self::CUSTOMERS,
            SyncEntity::NewsletterRecipient => self::RECIPIENTS,
            default => throw new \InvalidArgumentException('Contacts are built from customers and newsletter recipients only.'),
        };

        $rows = $this->connection->fetchAllAssociative(
            $sql,
            ['ids' => Uuid::fromHexToBytesList($entityIds)],
            ['ids' => ArrayParameterType::BINARY],
        );

        $records = [];
        foreach ($rows as $row) {
            if (!\is_string($row['id']) || !\is_string($row['channel'])) {
                continue;
            }
            $records[$row['id']] = new ContactRecord(
                $entity,
                $row['id'],
                $row['channel'],
                self::normalizeEmail(self::string($row['email']) ?? ''),
                self::string($row['first_name']),
                self::string($row['last_name']),
                self::string($row['phone']),
                self::string($row['language']),
                self::string($row['customer_group']),
                (bool) $row['guest'],
                self::string($row['newsletter']),
                (bool) $row['owned'],
            );
        }

        return $records;
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private static function string(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
