<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Privacy: the erasure (suppression) list and the data minimisation options of a connection.
 *
 * activecampaign_erasure keeps a keyed hash (HMAC with the kernel secret) of each erased e-mail address
 * per connection, so that a later sync never re-creates the person in ActiveCampaign.
 */
final class Migration1798761600AddPrivacy extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798761600;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_erasure` (
                `id` BINARY(16) NOT NULL,
                `connection_id` BINARY(16) NOT NULL,
                `email_hash` CHAR(64) NOT NULL,
                `mode` VARCHAR(16) NOT NULL,
                `source` VARCHAR(16) NOT NULL,
                `erased_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.activecampaign_erasure.email_hash` (`connection_id`, `email_hash`),
                CONSTRAINT `fk.activecampaign_erasure.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $exists = $connection->fetchOne(
            'SELECT 1 FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `COLUMN_NAME` = ?',
            ['activecampaign_connection', 'personal_data'],
        );
        if ($exists === false) {
            $connection->executeStatement('ALTER TABLE `activecampaign_connection` ADD COLUMN `personal_data` JSON NULL AFTER `contact_delete_mode`');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
