<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

enum ChannelConsentStatus: string
{
    case Granted = 'granted';
    case Withdrawn = 'withdrawn';
}
