<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Settings;

/**
 * Which orders become deals: only orders of companies (customer or billing address company set)
 * or every order.
 */
enum DealScope: string
{
    case B2b = 'b2b';
    case All = 'all';
}
