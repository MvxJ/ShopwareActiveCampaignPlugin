<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Refresh;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Queues the Rule Builder data pull for every active connection with the ruleBuilder module.
 */
final class RuleDataRefreshTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'mvx_active_campaign.rule_data_refresh';
    }

    public static function getDefaultInterval(): int
    {
        return 3600;
    }
}
