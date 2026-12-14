<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Product;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionSalesChannelDefinition;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reads the catalog options and the assigned sales channels by connection id (plain SQL, so the
 * payload builder depends on the id only) and keeps them until the container is reset or a
 * connection or an assignment is written. Two queries per connection.
 */
final class CatalogSettingsProvider implements EventSubscriberInterface, ResetInterface
{
    /** @var array<string, CatalogSettings> */
    private array $settings = [];

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ConnectionDefinition::ENTITY_NAME . '.written' => 'reset',
            ConnectionSalesChannelDefinition::ENTITY_NAME . '.written' => 'reset',
            ConnectionSalesChannelDefinition::ENTITY_NAME . '.deleted' => 'reset',
        ];
    }

    public function forConnection(string $connectionId): CatalogSettings
    {
        if (isset($this->settings[$connectionId])) {
            return $this->settings[$connectionId];
        }

        $id = Uuid::fromHexToBytes($connectionId);
        $row = $this->connection->fetchAssociative(
            'SELECT `deep_data_connection_id`, LOWER(HEX(`catalog_sales_channel_id`)) AS `channel`, `catalog_category_ids`, `catalog_only_available`
             FROM `activecampaign_connection` WHERE `id` = :id',
            ['id' => $id],
        );
        if ($row === false) {
            return new CatalogSettings();
        }

        $channels = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(cs.`sales_channel_id`)) FROM `activecampaign_connection_sales_channel` cs
             INNER JOIN `sales_channel` sc ON sc.`id` = cs.`sales_channel_id`
             WHERE cs.`connection_id` = :id ORDER BY sc.`created_at`, sc.`id`',
            ['id' => $id],
        );
        $categories = \is_string($row['catalog_category_ids']) ? json_decode($row['catalog_category_ids'], true) : null;

        return $this->settings[$connectionId] = new CatalogSettings(
            is_numeric($row['deep_data_connection_id']) ? (int) $row['deep_data_connection_id'] : null,
            array_values(array_filter($channels, 'is_string')),
            \is_string($row['channel']) && $row['channel'] !== '' ? $row['channel'] : null,
            \is_array($categories) ? array_values(array_map(strtolower(...), array_filter($categories, 'is_string'))) : [],
            (bool) $row['catalog_only_available'],
        );
    }

    /**
     * The catalog resync was started: the administration stops offering it.
     */
    public function clearChanged(string $connectionId): void
    {
        $this->connection->executeStatement(
            'UPDATE `activecampaign_connection` SET `catalog_settings_changed_at` = NULL WHERE `id` = ?',
            [Uuid::fromHexToBytes($connectionId)],
        );
    }

    public function reset(): void
    {
        $this->settings = [];
    }
}
