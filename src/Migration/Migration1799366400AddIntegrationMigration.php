<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Migration from another integration (IntegrationMigration):
 *
 *  - activecampaign_migration_run: one detect, dry run and apply run per connection with its mode,
 *    phase, resumable cursor, counts and the detection result (no personal data);
 *  - activecampaign_migration_item: the dry run report (contacts, e-commerce customers, orders and
 *    fields with their outcome); one row per run, kind and reference;
 *  - activecampaign_connection.deep_data_adopted: the DeepData connection was created by another
 *    integration and adopted, so the plugin never deletes it.
 */
final class Migration1799366400AddIntegrationMigration extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1799366400;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_migration_run` (
                `id` BINARY(16) NOT NULL,
                `connection_id` BINARY(16) NOT NULL,
                `mode` VARCHAR(16) NOT NULL,
                `status` VARCHAR(16) NOT NULL,
                `phase` VARCHAR(32) NULL,
                `cursor` JSON NULL,
                `counts` JSON NULL,
                `detected` JSON NULL,
                `options` JSON NULL,
                `legacy_deep_data_connection_id` VARCHAR(64) NULL,
                `error` VARCHAR(1024) NULL,
                `reviewed_at` DATETIME(3) NULL,
                `applied_at` DATETIME(3) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.activecampaign_migration_run.status` (`connection_id`, `status`),
                CONSTRAINT `fk.activecampaign_migration_run.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_migration_item` (
                `id` BINARY(16) NOT NULL,
                `run_id` BINARY(16) NOT NULL,
                `kind` VARCHAR(16) NOT NULL,
                `outcome` VARCHAR(16) NOT NULL,
                `ref_key` VARCHAR(255) NOT NULL,
                `email` VARCHAR(255) NULL,
                `shopware_entity_id` BINARY(16) NULL,
                `order_number` VARCHAR(64) NULL,
                `remote_id` VARCHAR(64) NULL,
                `detail` JSON NULL,
                `created_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.activecampaign_migration_item.ref` (`run_id`, `kind`, `ref_key`),
                KEY `idx.activecampaign_migration_item.outcome` (`run_id`, `kind`, `outcome`),
                KEY `idx.activecampaign_migration_item.email` (`email`),
                CONSTRAINT `fk.activecampaign_migration_item.run_id` FOREIGN KEY (`run_id`)
                    REFERENCES `activecampaign_migration_run` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $exists = $connection->fetchOne(
            'SELECT 1 FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `COLUMN_NAME` = ?',
            ['activecampaign_connection', 'deep_data_adopted'],
        );
        if ($exists === false) {
            $connection->executeStatement('ALTER TABLE `activecampaign_connection` ADD COLUMN `deep_data_adopted` TINYINT(1) NOT NULL DEFAULT 0 AFTER `deep_data_since`');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
