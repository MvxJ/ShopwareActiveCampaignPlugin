<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Event tracking: the allowlist of custom event names of a connection and the result of the last
 * ActiveCampaign tracking setup (site and event tracking switched on, whitelisted domains,
 * registered event names, derived site tracking account id).
 */
final class Migration1797897600AddTrackingSettings extends MigrationStep
{
    private const COLUMNS = [
        'custom_tracking_events' => 'ADD COLUMN `custom_tracking_events` JSON NULL AFTER `catalog_settings_changed_at`',
        'tracking_setup' => 'ADD COLUMN `tracking_setup` JSON NULL AFTER `custom_tracking_events`',
    ];

    public function getCreationTimestamp(): int
    {
        return 1797897600;
    }

    public function update(Connection $connection): void
    {
        foreach (self::COLUMNS as $column => $sql) {
            $exists = $connection->fetchOne(
                'SELECT 1 FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `COLUMN_NAME` = ?',
                ['activecampaign_connection', $column],
            );
            if ($exists === false) {
                $connection->executeStatement('ALTER TABLE `activecampaign_connection` ' . $sql);
            }
        }

        $constraint = $connection->fetchOne(
            'SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE `CONSTRAINT_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `CONSTRAINT_NAME` = ?',
            ['activecampaign_connection', 'json.activecampaign_connection.tracking_setup'],
        );
        if ($constraint === false) {
            $connection->executeStatement(
                'ALTER TABLE `activecampaign_connection`
                    ADD CONSTRAINT `json.activecampaign_connection.custom_tracking_events` CHECK (JSON_VALID(`custom_tracking_events`)),
                    ADD CONSTRAINT `json.activecampaign_connection.tracking_setup` CHECK (JSON_VALID(`tracking_setup`))',
            );
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
