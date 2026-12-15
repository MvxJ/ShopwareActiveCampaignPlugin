<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Preference;

/**
 * Stored choice of a customer for one list. "unsubscribed" always wins for that list; "subscribed"
 * takes effect when the list needs no consent or newsletter consent is granted.
 */
enum ListPreferenceStatus: string
{
    case Subscribed = 'subscribed';
    case Unsubscribed = 'unsubscribed';
}
