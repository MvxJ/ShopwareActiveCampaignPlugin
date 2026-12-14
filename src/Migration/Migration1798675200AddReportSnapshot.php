<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Local snapshot of the ActiveCampaign reports (campaigns, automations, goals, conversions,
 * e-commerce revenue) and the refresh state per connection and kind. The administration reads
 * only these tables; they are filled on the bulk lane.
 */
final class Migration1798675200AddReportSnapshot extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798675200;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_report_snapshot` (
                `connection_id` BINARY(16) NOT NULL,
                `kind` VARCHAR(16) NOT NULL,
                `remote_id` VARCHAR(64) NOT NULL,
                `period` VARCHAR(8) NOT NULL DEFAULT '',
                `name` VARCHAR(255) NULL,
                `status` VARCHAR(32) NULL,
                `parent_remote_id` VARCHAR(64) NULL,
                `sent_at` DATETIME(3) NULL,
                `metrics` JSON NOT NULL,
                `fetched_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`connection_id`, `kind`, `remote_id`, `period`),
                KEY `idx.activecampaign_report_snapshot.sent_at` (`connection_id`, `kind`, `sent_at`),
                CONSTRAINT `fk.activecampaign_report_snapshot.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_report_state` (
                `connection_id` BINARY(16) NOT NULL,
                `kind` VARCHAR(16) NOT NULL,
                `status` VARCHAR(16) NOT NULL,
                `message` VARCHAR(255) NULL,
                `fetched_at` DATETIME(3) NULL,
                `updated_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`connection_id`, `kind`),
                CONSTRAINT `fk.activecampaign_report_state.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
