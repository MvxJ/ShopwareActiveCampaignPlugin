<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\E2E\Support\MvxActiveCampaignE2e;

use Shopware\Core\Framework\Plugin;

/**
 * Test-only plugin of the E2E shop: routes the ActiveCampaign requests of MvxActiveCampaign to the
 * fake ActiveCampaign server (tests/E2E/fake-ac). Never install it in a real shop.
 */
final class MvxActiveCampaignE2e extends Plugin
{
}
