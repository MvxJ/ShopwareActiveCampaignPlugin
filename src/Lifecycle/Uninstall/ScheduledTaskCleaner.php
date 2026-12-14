<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Lifecycle\Uninstall;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

final readonly class ScheduledTaskCleaner implements UninstallCleanerInterface
{
    /**
     * LIKE pattern for task classes in the plugin namespace (backslashes escaped for LIKE).
     */
    public const CLASS_PATTERN = 'Mvx\\\\ActiveCampaign\\\\%';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function clean(UninstallContext $context): void
    {
        $this->connection->executeStatement(
            'DELETE FROM scheduled_task WHERE scheduled_task_class LIKE :pattern',
            ['pattern' => self::CLASS_PATTERN],
        );
    }

    public function getPriority(): int
    {
        return 0;
    }
}
