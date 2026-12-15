<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Assignment;

/**
 * What asked for a code: an ActiveCampaign automation (webhook action), a CMS form, a Flow Builder
 * action or the command line.
 */
enum CouponSource: string
{
    case Webhook = 'webhook';
    case Form = 'form';
    case Flow = 'flow';
    case Cli = 'cli';
}
