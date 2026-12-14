<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Field mapping: cache of the ActiveCampaign custom fields of a connection (with options and list
 * relations), the ActiveCampaign type of a mapped field (the payload builders format values by it
 * without reading the cache) and the time of the last mapping change (resync prompt).
 */
final class Migration1797552000AddFieldMetadata extends MigrationStep
{
    private const COLUMNS = [
        'activecampaign_field_mapping' => [
            'target_field_type' => 'ADD COLUMN `target_field_type` VARCHAR(16) NULL AFTER `target_field_label`',
        ],
        'activecampaign_connection' => [
            'field_mapping_changed_at' => 'ADD COLUMN `field_mapping_changed_at` DATETIME(3) NULL AFTER `contact_delete_mode`',
        ],
    ];

    public function getCreationTimestamp(): int
    {
        return 1797552000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_remote_field` (
                `connection_id` BINARY(16) NOT NULL,
                `remote_id` INT UNSIGNED NOT NULL,
                `title` VARCHAR(255) NOT NULL,
                `type` VARCHAR(16) NOT NULL,
                `perstag` VARCHAR(255) NOT NULL,
                `options` JSON NULL,
                `list_ids` JSON NULL,
                `fetched_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`connection_id`, `remote_id`),
                KEY `idx.activecampaign_remote_field.perstag` (`connection_id`, `perstag`),
                CONSTRAINT `json.activecampaign_remote_field.options` CHECK (JSON_VALID(`options`)),
                CONSTRAINT `json.activecampaign_remote_field.list_ids` CHECK (JSON_VALID(`list_ids`)),
                CONSTRAINT `fk.activecampaign_remote_field.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column => $sql) {
                $exists = $connection->fetchOne(
                    'SELECT 1 FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `COLUMN_NAME` = ?',
                    [$table, $column],
                );
                if ($exists === false) {
                    $connection->executeStatement('ALTER TABLE `' . $table . '` ' . $sql);
                }
            }
        }
    }
}
