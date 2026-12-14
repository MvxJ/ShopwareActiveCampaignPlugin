<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Consent;

/**
 * The consent cookie of the cookie group "ActiveCampaign". Shopware's cookie manager sets it on
 * accept; the storefront bridge for other consent tools (event "mvx-active-campaign:consent") sets
 * the same cookie, so the server reads one value.
 */
final class TrackingCookie
{
    public const NAME = 'mvx-active-campaign-tracking';
    public const VALUE = '1';
    public const EXPIRATION_DAYS = 30;

    public const SNIPPET_GROUP_NAME = 'mvx-active-campaign.cookie.groupName';
    public const SNIPPET_GROUP_DESCRIPTION = 'mvx-active-campaign.cookie.groupDescription';
    public const SNIPPET_COOKIE_NAME = 'mvx-active-campaign.cookie.trackingName';

    private function __construct()
    {
    }
}
