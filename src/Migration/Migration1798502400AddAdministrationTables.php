<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Administration module: the event log (warnings, errors and audited actions of the
 * "activecampaign" log channel, without payloads) and the per-connection resync runs.
 */
final class Migration1798502400AddAdministrationTables extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798502400;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_log` (
                `id` BINARY(16) NOT NULL,
                `connection_id` BINARY(16) NULL,
                `level` VARCHAR(16) NOT NULL,
                `category` VARCHAR(16) NOT NULL,
                `code` VARCHAR(64) NULL,
                `message` VARCHAR(1024) NOT NULL,
                `context` JSON NULL,
                `entity_name` VARCHAR(64) NULL,
                `entity_id` BINARY(16) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.activecampaign_log.connection_created` (`connection_id`, `created_at`),
                KEY `idx.activecampaign_log.level_created` (`level`, `created_at`),
                KEY `idx.activecampaign_log.created` (`created_at`),
                CONSTRAINT `json.activecampaign_log.context` CHECK (JSON_VALID(`context`)),
                CONSTRAINT `fk.activecampaign_log.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_sync_run` (
                `id` BINARY(16) NOT NULL,
                `connection_id` BINARY(16) NOT NULL,
                `sales_channel_id` BINARY(16) NULL,
                `types` JSON NOT NULL,
                `force` TINYINT(1) NOT NULL DEFAULT 0,
                `status` VARCHAR(16) NOT NULL,
                `trigger` VARCHAR(16) NOT NULL,
                `total` INT UNSIGNED NOT NULL DEFAULT 0,
                `processed` INT UNSIGNED NOT NULL DEFAULT 0,
                `error` VARCHAR(1024) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `started_at` DATETIME(3) NULL,
                `finished_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.activecampaign_sync_run.connection_status` (`connection_id`, `status`, `created_at`),
                CONSTRAINT `json.activecampaign_sync_run.types` CHECK (JSON_VALID(`types`)),
                CONSTRAINT `fk.activecampaign_sync_run.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_sync_run.sales_channel_id` FOREIGN KEY (`sales_channel_id`)
                    REFERENCES `sales_channel` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
