<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Task;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Requeues failed sync records whose retry time has come and pending records whose message was lost.
 */
final class SyncRetryTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'mvx_active_campaign.sync_retry';
    }

    public static function getDefaultInterval(): int
    {
        // Shopware's minimum for plugins; the first backoff (60 s) therefore ends within 5 minutes.
        return 300;
    }
}
