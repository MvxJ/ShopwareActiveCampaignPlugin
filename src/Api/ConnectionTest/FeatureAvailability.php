<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\ConnectionTest;

enum FeatureAvailability: string
{
    case Available = 'available';
    case Unavailable = 'unavailable';
    /** The probe failed for another reason (5xx, timeout, rate limit). */
    case Unknown = 'unknown';
}
