<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Cache of named ActiveCampaign objects of a connection (lists, automations; later modules add
 * kinds) for selects in the administration, e.g. the Flow Builder action modals.
 */
final class Migration1798243200AddRemoteMetadata extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798243200;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_remote_metadata` (
                `connection_id` BINARY(16) NOT NULL,
                `kind` VARCHAR(32) NOT NULL,
                `remote_id` VARCHAR(64) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `status` VARCHAR(32) NULL,
                `refreshed_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`connection_id`, `kind`, `remote_id`),
                CONSTRAINT `fk.activecampaign_remote_metadata.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
