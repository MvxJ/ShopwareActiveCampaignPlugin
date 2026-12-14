<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Indexer;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionSalesChannelDefinition;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Sales channels of records and the connection a module uses in a sales channel.
 *
 *  - customer, newsletter recipient, order, wishlist item (its wishlist's) and product review: their own sales channel (customers go to the
 *    connection of the channel they registered in only),
 *  - product: every sales channel the product (or its parent) is visible in, so a product may go to
 *    several connections, and the channels of connections that already have the product (so a
 *    product that lost its visibility is still sent there, to be hidden).
 *
 * Connections per (module, channel) come from ConnectionModuleGate and are memoized until a
 * connection or an assignment is written.
 */
final class ChannelConnectionMap implements EventSubscriberInterface, ResetInterface
{
    private const CHUNK_SIZE = 1000;

    /** @var list<string>|null */
    private ?array $assignedChannels = null;

    /** @var array<string, ConnectionEntity|null> keyed by module and channel */
    private array $connections = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly ConnectionModuleGate $gate,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ConnectionDefinition::ENTITY_NAME . '.written' => 'reset',
            ConnectionDefinition::ENTITY_NAME . '.deleted' => 'reset',
            ConnectionSalesChannelDefinition::ENTITY_NAME . '.written' => 'reset',
            ConnectionSalesChannelDefinition::ENTITY_NAME . '.deleted' => 'reset',
        ];
    }

    /**
     * One query per 1000 records.
     *
     * @param list<string> $entityIds
     *
     * @return array<string, list<string>> sales channel ids keyed by entity id; missing records are absent
     */
    public function salesChannelsOf(SyncEntity $entity, array $entityIds): array
    {
        $sql = match ($entity) {
            SyncEntity::Customer => 'SELECT LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`sales_channel_id`)) AS `channel` FROM `customer` WHERE `id` IN (:ids)',
            SyncEntity::NewsletterRecipient => 'SELECT LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`sales_channel_id`)) AS `channel` FROM `newsletter_recipient` WHERE `id` IN (:ids)',
            SyncEntity::Order => 'SELECT LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`sales_channel_id`)) AS `channel` FROM `order` WHERE `id` IN (:ids) AND `version_id` = :live',
            SyncEntity::Product => 'SELECT DISTINCT LOWER(HEX(p.`id`)) AS `id`, LOWER(HEX(pv.`sales_channel_id`)) AS `channel`
                FROM `product` p
                INNER JOIN `product_visibility` pv ON pv.`product_version_id` = p.`version_id` AND pv.`product_id` IN (p.`id`, p.`parent_id`)
                WHERE p.`id` IN (:ids) AND p.`version_id` = :live
                UNION SELECT LOWER(HEX(s.`product_id`)), LOWER(HEX(cs.`sales_channel_id`))
                FROM `activecampaign_sync_state` s
                INNER JOIN `activecampaign_connection_sales_channel` cs ON cs.`connection_id` = s.`connection_id`
                WHERE s.`product_id` IN (:ids) AND s.`product_version_id` = :live AND s.`remote_type` = \'product\'',
            SyncEntity::WishlistProduct => 'SELECT LOWER(HEX(wp.`id`)) AS `id`, LOWER(HEX(w.`sales_channel_id`)) AS `channel`
                FROM `customer_wishlist_product` wp INNER JOIN `customer_wishlist` w ON w.`id` = wp.`customer_wishlist_id` WHERE wp.`id` IN (:ids)',
            SyncEntity::ProductReview => 'SELECT LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`sales_channel_id`)) AS `channel` FROM `product_review` WHERE `id` IN (:ids)',
        };

        $channels = [];
        foreach (array_chunk(array_values(array_unique($entityIds)), self::CHUNK_SIZE) as $chunk) {
            $rows = $this->connection->fetchAllAssociative(
                $sql,
                ['ids' => Uuid::fromHexToBytesList($chunk), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
                ['ids' => ArrayParameterType::BINARY],
            );
            foreach ($rows as $row) {
                if (\is_string($row['id']) && \is_string($row['channel'])) {
                    $channels[$row['id']][] = $row['channel'];
                }
            }
        }

        return $channels;
    }

    /**
     * The connection the module uses in the sales channel, or null when the module is off there.
     */
    public function connectionFor(Module $module, string $salesChannelId): ?ConnectionEntity
    {
        $key = $module->value . ':' . $salesChannelId;
        if (!\array_key_exists($key, $this->connections)) {
            $this->connections[$key] = $this->gate->connectionFor($module, $salesChannelId, Context::createCLIContext());
        }

        return $this->connections[$key];
    }

    /**
     * True when at least one sales channel is assigned to a connection (without asking the gate).
     */
    public function hasAssignedChannels(): bool
    {
        return $this->assignedChannels() !== [];
    }

    /**
     * Sales channels in which the module runs (assigned to a usable connection that enables it).
     *
     * @return list<string>
     */
    public function enabledChannels(Module $module): array
    {
        return array_values(array_filter(
            $this->assignedChannels(),
            fn (string $channel): bool => $this->connectionFor($module, $channel) !== null,
        ));
    }

    /**
     * @return list<string>
     */
    private function assignedChannels(): array
    {
        return $this->assignedChannels ??= array_values(array_filter(
            $this->connection->fetchFirstColumn('SELECT LOWER(HEX(`sales_channel_id`)) FROM `' . ConnectionSalesChannelDefinition::ENTITY_NAME . '`'),
            'is_string',
        ));
    }

    public function reset(): void
    {
        $this->assignedChannels = null;
        $this->connections = [];
    }
}
