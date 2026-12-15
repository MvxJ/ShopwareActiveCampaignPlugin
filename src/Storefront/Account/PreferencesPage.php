<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Account;

use Mvx\ActiveCampaign\Contact\Preference\CustomerPreferences;
use Shopware\Storefront\Page\Page;

/**
 * Account page "Newsletter topics": the customer's list preferences.
 */
final class PreferencesPage extends Page
{
    protected CustomerPreferences $preferences;

    public function getPreferences(): CustomerPreferences
    {
        return $this->preferences;
    }

    public function setPreferences(CustomerPreferences $preferences): void
    {
        $this->preferences = $preferences;
    }
}
