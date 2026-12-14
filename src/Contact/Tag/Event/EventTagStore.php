<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Tag\Event;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\EventTag;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Event tags earned by customers and newsletter recipients per connection (plain SQL). Rows are
 * removed with their record (foreign keys). A customer also has the tags of the newsletter
 * recipient with its e-mail address in its sales channel (one contact).
 */
final readonly class EventTagStore
{
    private const TABLE = 'activecampaign_contact_event_tag';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function add(string $connectionId, SyncEntity $entity, string $entityId, EventTag $tag, \DateTimeImmutable $now): void
    {
        $id = Uuid::fromHexToBytes($entityId);
        $this->connection->executeStatement(
            'INSERT IGNORE INTO `' . self::TABLE . '` (`connection_id`, `entity_name`, `entity_id`, `tag_key`, `customer_id`, `newsletter_recipient_id`, `occurred_at`)
             VALUES (:connectionId, :entity, :id, :tag, :customerId, :recipientId, :now)',
            [
                'connectionId' => Uuid::fromHexToBytes($connectionId),
                'entity' => $entity->value,
                'id' => $id,
                'tag' => $tag->value,
                'customerId' => $entity === SyncEntity::Customer ? $id : null,
                'recipientId' => $entity === SyncEntity::NewsletterRecipient ? $id : null,
                'now' => $now->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            ],
        );
    }

    /**
     * @param list<string> $entityIds hex
     *
     * @return array<string, list<EventTag>> keyed by entity id
     */
    public function forRecords(SyncEntity $entity, array $entityIds, string $connectionId): array
    {
        if ($entityIds === []) {
            return [];
        }

        $sql = match ($entity) {
            SyncEntity::Customer => 'SELECT LOWER(HEX(et.`customer_id`)) AS `id`, et.`tag_key` FROM `' . self::TABLE . '` et
                    WHERE et.`connection_id` = :connectionId AND et.`customer_id` IN (:ids)
                UNION
                SELECT LOWER(HEX(c.`id`)) AS `id`, et.`tag_key` FROM `' . self::TABLE . '` et
                    INNER JOIN `newsletter_recipient` nr ON nr.`id` = et.`newsletter_recipient_id`
                    INNER JOIN `customer` c ON c.`email` = nr.`email` AND c.`sales_channel_id` = nr.`sales_channel_id`
                    WHERE et.`connection_id` = :connectionId AND c.`id` IN (:ids)',
            SyncEntity::NewsletterRecipient => 'SELECT LOWER(HEX(et.`newsletter_recipient_id`)) AS `id`, et.`tag_key` FROM `' . self::TABLE . '` et
                    WHERE et.`connection_id` = :connectionId AND et.`newsletter_recipient_id` IN (:ids)',
            default => throw new \InvalidArgumentException('Event tags belong to customers and newsletter recipients only.'),
        };

        $tags = [];
        foreach ($this->connection->fetchAllAssociative(
            $sql,
            ['connectionId' => Uuid::fromHexToBytes($connectionId), 'ids' => Uuid::fromHexToBytesList($entityIds)],
            ['ids' => ArrayParameterType::BINARY],
        ) as $row) {
            $tag = EventTag::tryFrom(\is_string($row['tag_key']) ? $row['tag_key'] : '');
            if ($tag !== null && \is_string($row['id'])) {
                $tags[$row['id']][] = $tag;
            }
        }

        return $tags;
    }

    /**
     * Non-cancelled orders (live version) of the customer in the connection's sales channels.
     */
    public function orderCount(string $connectionId, string $customerId): int
    {
        $count = $this->connection->fetchOne(
            'SELECT COUNT(DISTINCT o.`id`) FROM `order_customer` oc
             INNER JOIN `order` o ON o.`id` = oc.`order_id` AND o.`version_id` = oc.`order_version_id`
             INNER JOIN `state_machine_state` s ON s.`id` = o.`state_id`
             INNER JOIN `activecampaign_connection_sales_channel` cs ON cs.`sales_channel_id` = o.`sales_channel_id`
             WHERE cs.`connection_id` = :connectionId AND oc.`customer_id` = :customerId
               AND o.`version_id` = :live AND s.`technical_name` <> :cancelled',
            [
                'connectionId' => Uuid::fromHexToBytes($connectionId),
                'customerId' => Uuid::fromHexToBytes($customerId),
                'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'cancelled' => 'cancelled',
            ],
        );

        return is_numeric($count) ? (int) $count : 0;
    }
}
