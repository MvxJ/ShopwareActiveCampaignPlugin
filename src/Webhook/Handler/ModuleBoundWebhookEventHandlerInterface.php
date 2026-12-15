<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Handler;

use Mvx\ActiveCampaign\Config\Module;

/**
 * A webhook event handler that belongs to another module than "webhooks" (e.g. coupon requests of
 * the coupons module): its events are processed when that module is on.
 */
interface ModuleBoundWebhookEventHandlerInterface extends WebhookEventHandlerInterface
{
    public function module(): Module;
}
