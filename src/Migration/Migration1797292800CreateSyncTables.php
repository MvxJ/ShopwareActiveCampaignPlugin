<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Sync state and the per-connection mappings (fields, mailing lists, tag rules).
 *
 * A sync state row belongs to one Shopware record, one connection and one kind of ActiveCampaign
 * object. Besides the generic entity_name / entity_id pair exactly one typed foreign key column is
 * set, so that deleting the record removes its rows in the database. Orders and products are
 * versioned: their rows always reference the live version.
 *
 * No core table is altered; a full uninstall drops all tables (PluginTables::ALL).
 */
final class Migration1797292800CreateSyncTables extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1797292800;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_sync_state` (
                `id` BINARY(16) NOT NULL,
                `connection_id` BINARY(16) NOT NULL,
                `entity_name` VARCHAR(64) NOT NULL,
                `entity_id` BINARY(16) NOT NULL,
                `customer_id` BINARY(16) NULL,
                `newsletter_recipient_id` BINARY(16) NULL,
                `order_id` BINARY(16) NULL,
                `order_version_id` BINARY(16) NULL,
                `product_id` BINARY(16) NULL,
                `product_version_id` BINARY(16) NULL,
                `remote_type` VARCHAR(32) NOT NULL,
                `remote_id` VARCHAR(64) NULL,
                `remote_refs` JSON NULL,
                `payload_hash` CHAR(64) NULL,
                `pending_hash` CHAR(64) NULL,
                `status` VARCHAR(16) NOT NULL DEFAULT 'pending',
                `attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                `last_error_code` VARCHAR(64) NULL,
                `last_error` VARCHAR(1024) NULL,
                `next_attempt_at` DATETIME(3) NULL,
                `queued_at` DATETIME(3) NULL,
                `synced_at` DATETIME(3) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.activecampaign_sync_state.entity` (`entity_name`, `entity_id`, `connection_id`, `remote_type`),
                KEY `idx.activecampaign_sync_state.retry` (`status`, `next_attempt_at`),
                KEY `idx.activecampaign_sync_state.remote` (`connection_id`, `remote_type`, `remote_id`),
                KEY `idx.activecampaign_sync_state.connection_status` (`connection_id`, `status`),
                CONSTRAINT `json.activecampaign_sync_state.remote_refs` CHECK (JSON_VALID(`remote_refs`)),
                CONSTRAINT `fk.activecampaign_sync_state.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_sync_state.customer_id` FOREIGN KEY (`customer_id`)
                    REFERENCES `customer` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_sync_state.newsletter_recipient_id` FOREIGN KEY (`newsletter_recipient_id`)
                    REFERENCES `newsletter_recipient` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_sync_state.order_id` FOREIGN KEY (`order_id`, `order_version_id`)
                    REFERENCES `order` (`id`, `version_id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_sync_state.product_id` FOREIGN KEY (`product_id`, `product_version_id`)
                    REFERENCES `product` (`id`, `version_id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_field_mapping` (
                `id` BINARY(16) NOT NULL,
                `connection_id` BINARY(16) NOT NULL,
                `target_object` VARCHAR(32) NOT NULL,
                `target_field` VARCHAR(255) NOT NULL,
                `target_field_label` VARCHAR(255) NULL,
                `source_type` VARCHAR(32) NOT NULL,
                `source_path` VARCHAR(255) NULL,
                `transformations` JSON NULL,
                `direction` VARCHAR(8) NOT NULL DEFAULT 'out',
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `position` INT NOT NULL DEFAULT 0,
                `is_default` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.activecampaign_field_mapping.target` (`connection_id`, `target_object`, `target_field`),
                KEY `idx.activecampaign_field_mapping.active` (`connection_id`, `active`, `direction`),
                CONSTRAINT `json.activecampaign_field_mapping.transformations` CHECK (JSON_VALID(`transformations`)),
                CONSTRAINT `fk.activecampaign_field_mapping.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_list_mapping` (
                `id` BINARY(16) NOT NULL,
                `connection_id` BINARY(16) NOT NULL,
                `audience` VARCHAR(16) NOT NULL DEFAULT 'any',
                `sales_channel_id` BINARY(16) NULL,
                `language_id` BINARY(16) NULL,
                `customer_group_id` BINARY(16) NULL,
                `list_id` VARCHAR(64) NOT NULL,
                `list_name` VARCHAR(255) NULL,
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.activecampaign_list_mapping.active` (`connection_id`, `active`),
                CONSTRAINT `fk.activecampaign_list_mapping.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_list_mapping.sales_channel_id` FOREIGN KEY (`sales_channel_id`)
                    REFERENCES `sales_channel` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_list_mapping.language_id` FOREIGN KEY (`language_id`)
                    REFERENCES `language` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_list_mapping.customer_group_id` FOREIGN KEY (`customer_group_id`)
                    REFERENCES `customer_group` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_tag_rule` (
                `id` BINARY(16) NOT NULL,
                `connection_id` BINARY(16) NOT NULL,
                `rule_id` BINARY(16) NOT NULL,
                `tag_name` VARCHAR(255) NOT NULL,
                `tag_id` VARCHAR(64) NULL,
                `action` VARCHAR(8) NOT NULL DEFAULT 'add',
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `position` INT NOT NULL DEFAULT 0,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.activecampaign_tag_rule.rule_tag` (`connection_id`, `rule_id`, `tag_name`, `action`),
                KEY `idx.activecampaign_tag_rule.active` (`connection_id`, `active`),
                CONSTRAINT `fk.activecampaign_tag_rule.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_tag_rule.rule_id` FOREIGN KEY (`rule_id`)
                    REFERENCES `rule` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
