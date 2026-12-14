<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Per-connection switches of business events (Config\BusinessEvent); NULL or a missing key means
 * the event's default.
 */
final class Migration1797379200AddConnectionEventToggles extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1797379200;
    }

    public function update(Connection $connection): void
    {
        $exists = $connection->fetchOne(
            'SELECT 1 FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `COLUMN_NAME` = ?',
            ['activecampaign_connection', 'event_toggles'],
        );
        if ($exists !== false) {
            return;
        }

        $connection->executeStatement(<<<'SQL'
            ALTER TABLE `activecampaign_connection`
                ADD COLUMN `event_toggles` JSON NULL AFTER `module_toggles`,
                ADD CONSTRAINT `json.activecampaign_connection.event_toggles` CHECK (JSON_VALID(`event_toggles`))
            SQL);
    }
}
