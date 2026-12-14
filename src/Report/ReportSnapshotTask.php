<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Report;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Queues a report snapshot refresh for every active connection every six hours.
 */
final class ReportSnapshotTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'mvx_active_campaign.report_snapshot';
    }

    public static function getDefaultInterval(): int
    {
        return 21600;
    }
}
