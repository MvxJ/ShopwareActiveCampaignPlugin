<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Preference;

/**
 * Where a list preference or an SMS/WhatsApp consent was set (stored with it as proof).
 */
enum PreferenceSource: string
{
    case Account = 'account';
    case StoreApi = 'store_api';
    case Registration = 'registration';
    case Checkout = 'checkout';
    case ActiveCampaign = 'activecampaign';
    case Admin = 'admin';
    case Form = 'form';
}
