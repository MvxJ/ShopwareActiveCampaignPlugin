<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Customer preferences: list mapping columns (customer can manage the list, offered at signup,
 * position, labels per language) and the list preferences of an address per connection and sales
 * channel.
 */
final class Migration1798934400AddListPreferences extends MigrationStep
{
    /** @var array<string, string> list mapping column => definition */
    private const MAPPING_COLUMNS = [
        'customer_manageable' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'offer_at_signup' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'position' => 'INT NOT NULL DEFAULT 0',
        'labels' => 'JSON NULL',
    ];

    public function getCreationTimestamp(): int
    {
        return 1798934400;
    }

    public function update(Connection $connection): void
    {
        foreach (self::MAPPING_COLUMNS as $column => $definition) {
            if (!$this->hasColumn($connection, 'activecampaign_list_mapping', $column)) {
                $connection->executeStatement(\sprintf('ALTER TABLE `activecampaign_list_mapping` ADD COLUMN `%s` %s', $column, $definition));
            }
        }

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_list_preference` (
                `id` BINARY(16) NOT NULL,
                `connection_id` BINARY(16) NOT NULL,
                `sales_channel_id` BINARY(16) NOT NULL,
                `email` VARCHAR(255) NOT NULL,
                `customer_id` BINARY(16) NULL,
                `list_id` VARCHAR(64) NOT NULL,
                `status` VARCHAR(16) NOT NULL,
                `source` VARCHAR(32) NOT NULL,
                `consent_text` VARCHAR(1024) NULL,
                `ip_hash` VARCHAR(64) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.activecampaign_list_preference.address_list` (`connection_id`, `sales_channel_id`, `email`, `list_id`),
                KEY `idx.activecampaign_list_preference.email` (`email`),
                CONSTRAINT `fk.activecampaign_list_preference.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_list_preference.sales_channel_id` FOREIGN KEY (`sales_channel_id`)
                    REFERENCES `sales_channel` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_list_preference.customer_id` FOREIGN KEY (`customer_id`)
                    REFERENCES `customer` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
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
