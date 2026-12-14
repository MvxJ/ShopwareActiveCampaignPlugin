<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Contact options of a connection (guests, note, delete reaction) and the consent flag of list
 * mappings (a mapping without it may add customers without newsletter consent).
 */
final class Migration1797465600AddContactSettings extends MigrationStep
{
    private const COLUMNS = [
        'activecampaign_connection' => [
            'sync_guests' => 'ADD COLUMN `sync_guests` TINYINT(1) NOT NULL DEFAULT 0 AFTER `event_toggles`',
            'contact_note' => 'ADD COLUMN `contact_note` TINYINT(1) NOT NULL DEFAULT 1 AFTER `sync_guests`',
            'contact_delete_mode' => "ADD COLUMN `contact_delete_mode` VARCHAR(16) NOT NULL DEFAULT 'delete' AFTER `contact_note`",
        ],
        'activecampaign_list_mapping' => [
            'requires_consent' => 'ADD COLUMN `requires_consent` TINYINT(1) NOT NULL DEFAULT 1 AFTER `list_name`',
        ],
    ];

    public function getCreationTimestamp(): int
    {
        return 1797465600;
    }

    public function update(Connection $connection): void
    {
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
