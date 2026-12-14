<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Cart;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Finds carts that were not changed for the connection's abandonment delay and queues them.
 */
final class CartScanTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'mvx_active_campaign.abandoned_cart_scan';
    }

    public static function getDefaultInterval(): int
    {
        return 300;
    }
}
