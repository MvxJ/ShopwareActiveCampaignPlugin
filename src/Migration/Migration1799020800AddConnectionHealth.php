<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Connection health: since when a connection has been failing (unhealthy_since) and when the
 * administration was alerted about it (health_alerted_at), written by Health\ConnectionHealthMonitor.
 */
final class Migration1799020800AddConnectionHealth extends MigrationStep
{
    private const COLUMNS = [
        'unhealthy_since' => 'DATETIME(3) NULL',
        'health_alerted_at' => 'DATETIME(3) NULL',
    ];

    public function getCreationTimestamp(): int
    {
        return 1799020800;
    }

    public function update(Connection $connection): void
    {
        foreach (self::COLUMNS as $column => $definition) {
            if (!$this->hasColumn($connection, $column)) {
                $connection->executeStatement(\sprintf('ALTER TABLE `activecampaign_connection` ADD COLUMN `%s` %s', $column, $definition));
            }
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function hasColumn(Connection $connection, string $column): bool
    {
        return $connection->fetchOne(
            'SELECT 1 FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `COLUMN_NAME` = ?',
            ['activecampaign_connection', $column],
        ) !== false;
    }
}
