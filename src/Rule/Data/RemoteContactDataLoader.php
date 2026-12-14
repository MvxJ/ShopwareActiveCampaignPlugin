<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Data;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Webhook\Inbound\RemoteContactStore;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Reads the stored ActiveCampaign data of one customer with one indexed query: the row linked to
 * the customer, else the row with the customer's e-mail address (guests, customers that webhooks
 * did not link). Never calls ActiveCampaign.
 */
final readonly class RemoteContactDataLoader
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function load(string $connectionId, string $customerId, string $email): ActiveCampaignContactData
    {
        $row = $this->connection->fetchAssociative(
            'SELECT `remote_id`, `tags`, `list_statuses`, `bounce_type`, `scores`, `refreshed_at` FROM `' . RemoteContactStore::TABLE . '`
             WHERE `connection_id` = :connectionId AND (`customer_id` = :customerId OR `email` = :email)
             ORDER BY (`customer_id` <=> :customerId) DESC, `last_event_at` DESC LIMIT 1',
            [
                'connectionId' => Uuid::fromHexToBytes($connectionId),
                'customerId' => Uuid::fromHexToBytes($customerId),
                'email' => mb_strtolower(trim($email)),
            ],
        );

        return $row === false ? ActiveCampaignContactData::empty($connectionId) : self::fromRow($connectionId, $row);
    }

    /**
     * The ActiveCampaign contact id of the stored row, if any (same lookup as load()).
     */
    public function remoteId(string $connectionId, string $customerId, string $email): ?string
    {
        $id = $this->connection->fetchOne(
            'SELECT `remote_id` FROM `' . RemoteContactStore::TABLE . '`
             WHERE `connection_id` = :connectionId AND (`customer_id` = :customerId OR `email` = :email)
             ORDER BY (`customer_id` <=> :customerId) DESC LIMIT 1',
            ['connectionId' => Uuid::fromHexToBytes($connectionId), 'customerId' => Uuid::fromHexToBytes($customerId), 'email' => mb_strtolower(trim($email))],
        );

        return \is_scalar($id) && $id !== '' ? (string) $id : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(string $connectionId, array $row): ActiveCampaignContactData
    {
        $tags = \is_string($row['tags'] ?? null) ? json_decode($row['tags'], true) : null;
        $lists = [];
        foreach (RemoteContactStore::statuses($row['list_statuses'] ?? null) as $listId => $entry) {
            $lists[$listId] = $entry['status'];
        }
        $refreshedAt = \is_string($row['refreshed_at'] ?? null) ? new \DateTimeImmutable($row['refreshed_at'], new \DateTimeZone('UTC')) : null;

        return new ActiveCampaignContactData(
            $connectionId,
            \is_array($tags) ? array_values(array_filter($tags, 'is_string')) : [],
            $lists,
            \is_string($row['bounce_type'] ?? null) && $row['bounce_type'] !== '' ? $row['bounce_type'] : null,
            RemoteContactStore::scores($row['scores'] ?? null),
            $refreshedAt,
        );
    }
}
