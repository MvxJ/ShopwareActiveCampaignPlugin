<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * ActiveCampaign connections and their sales channels. A sales channel belongs to at most one
 * connection (unique sales_channel_id), so data of one channel can only reach one account.
 *
 * The *_ciphertext columns are not mapped in the DAL definition: only ConnectionSecretStore reads
 * and writes them.
 */
final class Migration1797206400CreateConnectionTables extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1797206400;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_connection` (
                `id` BINARY(16) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `api_url` VARCHAR(255) NOT NULL,
                `api_key_ciphertext` TEXT NULL,
                `api_key_hint` VARCHAR(8) NULL,
                `tracking_account_id` VARCHAR(64) NULL,
                `event_key_ciphertext` TEXT NULL,
                `event_key_hint` VARCHAR(8) NULL,
                `deep_data_connection_id` VARCHAR(64) NULL,
                `logo_url` VARCHAR(1024) NULL,
                `account_name` VARCHAR(255) NULL,
                `status` VARCHAR(32) NOT NULL DEFAULT 'untested',
                `last_tested_at` DATETIME(3) NULL,
                `last_test_error` VARCHAR(1024) NULL,
                `features` JSON NULL,
                `default_list_id` VARCHAR(64) NULL,
                `default_tags` JSON NULL,
                `double_opt_in_mode` VARCHAR(16) NOT NULL DEFAULT 'shopware',
                `module_toggles` JSON NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.activecampaign_connection.active` (`active`),
                CONSTRAINT `json.activecampaign_connection.features` CHECK (JSON_VALID(`features`)),
                CONSTRAINT `json.activecampaign_connection.default_tags` CHECK (JSON_VALID(`default_tags`)),
                CONSTRAINT `json.activecampaign_connection.module_toggles` CHECK (JSON_VALID(`module_toggles`))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_connection_sales_channel` (
                `connection_id` BINARY(16) NOT NULL,
                `sales_channel_id` BINARY(16) NOT NULL,
                PRIMARY KEY (`connection_id`, `sales_channel_id`),
                UNIQUE KEY `uniq.activecampaign_connection_sales_channel.sales_channel_id` (`sales_channel_id`),
                CONSTRAINT `fk.activecampaign_connection_sales_channel.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_connection_sales_channel.sales_channel_id` FOREIGN KEY (`sales_channel_id`)
                    REFERENCES `sales_channel` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
