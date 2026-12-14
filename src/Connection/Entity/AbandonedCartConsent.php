<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Entity;

/**
 * Which abandoned carts are sent: only those of customers with newsletter consent (default), or
 * those of every customer with an e-mail address (the merchant is responsible for the legal basis).
 */
enum AbandonedCartConsent: string
{
    case Newsletter = 'newsletter';
    case All = 'all';
}
