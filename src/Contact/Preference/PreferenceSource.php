<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Preference;

/**
 * Where a list preference was set (stored with the preference as proof).
 */
enum PreferenceSource: string
{
    case Account = 'account';
    case StoreApi = 'store_api';
    case Registration = 'registration';
    case Checkout = 'checkout';
    case ActiveCampaign = 'activecampaign';
    case Admin = 'admin';
}
