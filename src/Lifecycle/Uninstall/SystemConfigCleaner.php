<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Lifecycle\Uninstall;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

/**
 * Shopware removes only the keys declared in config.xml; this also removes keys written by code.
 */
final readonly class SystemConfigCleaner implements UninstallCleanerInterface
{
    public const KEY_PATTERN = 'MvxActiveCampaign.%';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function clean(UninstallContext $context): void
    {
        $this->connection->executeStatement(
            'DELETE FROM system_config WHERE configuration_key LIKE :pattern',
            ['pattern' => self::KEY_PATTERN],
        );
    }

    public function getPriority(): int
    {
        return 0;
    }
}
