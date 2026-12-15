<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Pool;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Tops up the code pools of the coupon campaigns, blocks expired codes and returns old
 * reservations to the pool (CouponMaintenance).
 */
final class CouponPoolTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'mvx_active_campaign.coupon_pool';
    }

    public static function getDefaultInterval(): int
    {
        return 900;
    }
}
