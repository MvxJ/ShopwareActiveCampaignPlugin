<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Custom objects: sync state of wishlist items and product reviews (unversioned foreign keys that
 * cascade with the record), the per-connection type switches and the state of the ActiveCampaign
 * schemas the plugin provisioned or adopted.
 */
final class Migration1798848000AddCustomObjects extends MigrationStep
{
    /** @var array<string, string> sync state column => referenced table */
    private const STATE_COLUMNS = [
        'customer_wishlist_product_id' => 'customer_wishlist_product',
        'product_review_id' => 'product_review',
    ];

    public function getCreationTimestamp(): int
    {
        return 1798848000;
    }

    public function update(Connection $connection): void
    {
        foreach (self::STATE_COLUMNS as $column => $table) {
            if ($this->hasColumn($connection, 'activecampaign_sync_state', $column)) {
                continue;
            }
            $connection->executeStatement(\sprintf(
                'ALTER TABLE `activecampaign_sync_state`
                    ADD COLUMN `%1$s` BINARY(16) NULL AFTER `product_version_id`,
                    ADD CONSTRAINT `fk.activecampaign_sync_state.%1$s` FOREIGN KEY (`%1$s`)
                        REFERENCES `%2$s` (`id`) ON DELETE CASCADE ON UPDATE CASCADE',
                $column,
                $table,
            ));
        }

        if (!$this->hasColumn($connection, 'activecampaign_connection', 'custom_object_settings')) {
            $connection->executeStatement(
                'ALTER TABLE `activecampaign_connection`
                    ADD COLUMN `custom_object_settings` JSON NULL,
                    ADD CONSTRAINT `json.activecampaign_connection.custom_object_settings` CHECK (JSON_VALID(`custom_object_settings`))',
            );
        }

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_custom_object_schema` (
                `connection_id` BINARY(16) NOT NULL,
                `type_key` VARCHAR(64) NOT NULL,
                `schema_id` VARCHAR(64) NULL,
                `slug` VARCHAR(191) NOT NULL,
                `version` INT NOT NULL DEFAULT 0,
                `status` VARCHAR(16) NOT NULL,
                `last_error` VARCHAR(1024) NULL,
                `synced_at` DATETIME(3) NULL,
                `updated_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`connection_id`, `type_key`),
                CONSTRAINT `fk.activecampaign_custom_object_schema.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function hasColumn(Connection $connection, string $table, string $column): bool
    {
        return $connection->fetchOne(
            'SELECT 1 FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `COLUMN_NAME` = ?',
            [$table, $column],
        ) !== false;
    }
}
