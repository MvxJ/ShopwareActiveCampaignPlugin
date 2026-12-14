<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Embed;

/**
 * Consent cookie of embedded ActiveCampaign forms, an entry of the cookie group "ActiveCampaign"
 * (owned by tracking). The storefront loads an embed script only when it is set.
 */
final class EmbedCookie
{
    public const NAME = 'mvx-active-campaign-forms';
    public const VALUE = '1';
    public const EXPIRATION_DAYS = 30;
    public const SNIPPET_NAME = 'mvx-active-campaign.cookie.formsName';

    private function __construct()
    {
    }
}
