<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * CRM module: the per-connection CRM settings (JSON), the accounts the plugin knows per company key
 * (several customers of one company share one ActiveCampaign account) and the parent id of cached
 * metadata (the pipeline of a deal stage).
 */
final class Migration1798416000AddCrm extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798416000;
    }

    public function update(Connection $connection): void
    {
        $columns = array_map('strtolower', array_keys($connection->createSchemaManager()->listTableColumns('activecampaign_connection')));
        if (!\in_array('crm_settings', $columns, true)) {
            $connection->executeStatement(
                'ALTER TABLE `activecampaign_connection`
                    ADD COLUMN `crm_settings` JSON NULL,
                    ADD CONSTRAINT `json.activecampaign_connection.crm_settings` CHECK (JSON_VALID(`crm_settings`))',
            );
        }

        $columns = array_map('strtolower', array_keys($connection->createSchemaManager()->listTableColumns('activecampaign_remote_metadata')));
        if (!\in_array('parent_remote_id', $columns, true)) {
            $connection->executeStatement('ALTER TABLE `activecampaign_remote_metadata` ADD COLUMN `parent_remote_id` VARCHAR(64) NULL AFTER `status`');
        }

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_crm_account` (
                `connection_id` BINARY(16) NOT NULL,
                `account_key` VARCHAR(191) NOT NULL,
                `remote_id` VARCHAR(64) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `created_by_plugin` TINYINT(1) NOT NULL DEFAULT 0,
                `updated_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`connection_id`, `account_key`),
                CONSTRAINT `fk.activecampaign_crm_account.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
