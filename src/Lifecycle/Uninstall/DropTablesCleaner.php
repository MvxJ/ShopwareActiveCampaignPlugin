<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Lifecycle\Uninstall;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

final readonly class DropTablesCleaner implements UninstallCleanerInterface
{
    /**
     * @param list<string> $tables
     */
    public function __construct(
        private Connection $connection,
        private array $tables = PluginTables::ALL,
    ) {
    }

    public function clean(UninstallContext $context): void
    {
        if ($this->tables === []) {
            return;
        }

        $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');

        try {
            foreach ($this->tables as $table) {
                if (preg_match('/^[a-z0-9_]+$/', $table) !== 1) {
                    throw new \InvalidArgumentException(\sprintf('Invalid table name "%s".', $table));
                }

                $this->connection->executeStatement(\sprintf('DROP TABLE IF EXISTS `%s`', $table));
            }
        } finally {
            $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    public function getPriority(): int
    {
        return -100;
    }
}
