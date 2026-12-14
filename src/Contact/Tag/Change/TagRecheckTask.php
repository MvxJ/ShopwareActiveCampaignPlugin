<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Tag\Change;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Re-checks the tags of all contacts once a day when an active tag rule uses a time-based
 * condition (days since the last order, age, birthday, date or time range, day of week): their
 * result changes without any record change.
 */
final class TagRecheckTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'mvx_active_campaign.tag_recheck';
    }

    public static function getDefaultInterval(): int
    {
        return 86400;
    }
}
