<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Task;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Removes skipped sync state rows that were not touched for 30 days.
 */
final class SyncPruneTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'mvx_active_campaign.sync_prune';
    }

    public static function getDefaultInterval(): int
    {
        return 86400;
    }
}
