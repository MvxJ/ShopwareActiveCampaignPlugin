<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Health;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Watches the connections and alerts the administration about lasting outages (ConnectionHealthMonitor).
 */
final class HealthCheckTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'mvx_active_campaign.health_check';
    }

    public static function getDefaultInterval(): int
    {
        return 300;
    }
}
