<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Assignment;

/**
 * State of a code given to a contact: reserved (taken from the pool, not yet in ActiveCampaign),
 * sent (written into the contact's field), redeemed (used in an order), void (replaced or erased)
 * or expired (its own validity ended; the code was blocked in Shopware).
 */
enum AssignmentStatus: string
{
    case Reserved = 'reserved';
    case Sent = 'sent';
    case Redeemed = 'redeemed';
    case Void = 'void';
    case Expired = 'expired';

    public const ACTIVE = ['reserved', 'sent'];
}
