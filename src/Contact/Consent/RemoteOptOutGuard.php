<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Consent;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Lists a contact unsubscribed from in ActiveCampaign (reported by webhooks) that the contact sync
 * must not set active again by itself: lists without a consent requirement are otherwise always
 * active. The opt-out holds until the customer grants newsletter consent in Shopware after it, or a
 * subscribe webhook reports the list active again. One query per batch.
 */
final readonly class RemoteOptOutGuard
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param list<string> $customerIds
     *
     * @return array<string, array<string, true>> blocked list ids keyed by customer id
     */
    public function blockedLists(string $connectionId, array $customerIds): array
    {
        if ($customerIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(rc.`customer_id`)) AS `customer_id`, rc.`list_statuses`,
                (SELECT MAX(COALESCE(nr.`confirmed_at`, nr.`updated_at`, nr.`created_at`)) FROM `newsletter_recipient` nr
                 INNER JOIN `customer` c ON c.`id` = rc.`customer_id`
                 WHERE LOWER(nr.`email`) = LOWER(c.`email`) AND nr.`sales_channel_id` = c.`sales_channel_id` AND nr.`status` IN (\'optIn\', \'direct\')) AS `consent_at`
             FROM `activecampaign_remote_contact` rc
             WHERE rc.`connection_id` = :connectionId AND rc.`customer_id` IN (:ids) AND rc.`list_statuses` IS NOT NULL',
            ['connectionId' => Uuid::fromHexToBytes($connectionId), 'ids' => Uuid::fromHexToBytesList($customerIds)],
            ['ids' => ArrayParameterType::BINARY],
        );

        $blocked = [];
        foreach ($rows as $row) {
            $statuses = \is_string($row['list_statuses']) ? json_decode($row['list_statuses'], true) : null;
            $consentAt = \is_string($row['consent_at']) ? $row['consent_at'] : null;
            foreach (\is_array($statuses) ? $statuses : [] as $listId => $entry) {
                if (!\is_array($entry) || ($entry['status'] ?? null) !== 'unsubscribed') {
                    continue;
                }
                $at = \is_string($entry['at'] ?? null) ? $entry['at'] : null;
                // both are UTC in the storage format, so they compare as strings
                if ($consentAt === null || $at === null || $consentAt < $at) {
                    $blocked[self::str($row['customer_id'])][(string) $listId] = true;
                }
            }
        }

        return $blocked;
    }

    private static function str(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
