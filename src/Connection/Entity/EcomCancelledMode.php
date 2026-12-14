<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Entity;

/**
 * What a cancelled or refunded order becomes in ActiveCampaign, which has no order status: the
 * e-commerce order is kept with all amounts set to 0 (purchase history stays, revenue is
 * corrected) or deleted.
 */
enum EcomCancelledMode: string
{
    case Zero = 'zero';
    case Delete = 'delete';
}
