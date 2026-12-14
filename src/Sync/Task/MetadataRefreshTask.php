<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Task;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Queues a metadata refresh (lists, tags, fields, ...) for every active connection.
 */
final class MetadataRefreshTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'mvx_active_campaign.metadata_refresh';
    }

    public static function getDefaultInterval(): int
    {
        return 3600;
    }
}
