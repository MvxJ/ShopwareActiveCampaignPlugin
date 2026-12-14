<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Product catalog options of a connection: the sales channel whose language, currency, prices and
 * URLs the catalog uses, a category filter, "only available products" and the time of the last
 * change of these options (the administration then offers a catalog resync).
 */
final class Migration1797811200AddCatalogSettings extends MigrationStep
{
    private const COLUMNS = [
        'catalog_sales_channel_id' => 'ADD COLUMN `catalog_sales_channel_id` BINARY(16) NULL AFTER `abandoned_cart_consent`',
        'catalog_category_ids' => 'ADD COLUMN `catalog_category_ids` JSON NULL AFTER `catalog_sales_channel_id`',
        'catalog_only_available' => 'ADD COLUMN `catalog_only_available` TINYINT(1) NOT NULL DEFAULT 0 AFTER `catalog_category_ids`',
        'catalog_settings_changed_at' => 'ADD COLUMN `catalog_settings_changed_at` DATETIME(3) NULL AFTER `catalog_only_available`',
    ];

    public function getCreationTimestamp(): int
    {
        return 1797811200;
    }

    public function update(Connection $connection): void
    {
        foreach (self::COLUMNS as $column => $sql) {
            $exists = $connection->fetchOne(
                'SELECT 1 FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `COLUMN_NAME` = ?',
                ['activecampaign_connection', $column],
            );
            if ($exists === false) {
                $connection->executeStatement('ALTER TABLE `activecampaign_connection` ' . $sql);
            }
        }

        $constraint = $connection->fetchOne(
            'SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE `CONSTRAINT_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `CONSTRAINT_NAME` = ?',
            ['activecampaign_connection', 'fk.activecampaign_connection.catalog_sales_channel_id'],
        );
        if ($constraint === false) {
            $connection->executeStatement(
                'ALTER TABLE `activecampaign_connection`
                    ADD CONSTRAINT `json.activecampaign_connection.catalog_category_ids` CHECK (JSON_VALID(`catalog_category_ids`)),
                    ADD CONSTRAINT `fk.activecampaign_connection.catalog_sales_channel_id` FOREIGN KEY (`catalog_sales_channel_id`)
                        REFERENCES `sales_channel` (`id`) ON DELETE SET NULL ON UPDATE CASCADE',
            );
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
