<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Mvx\ActiveCampaign\Contact\Preference\CustomerPreferences;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SalesChannel\StoreApiResponse;

/**
 * Preferences of the customer; after a change also "pending" (a subscription waits for the double
 * opt-in confirmation). Never cached.
 *
 * @extends StoreApiResponse<ArrayStruct<array{lists: list<array{listId: string, label: string, description: ?string, status: string, syncing: bool}>, newsletter: array{status: ?string}, doubleOptIn: bool, pending?: bool}>>
 */
final class CustomerPreferencesResponse extends StoreApiResponse
{
    public function __construct(
        private readonly CustomerPreferences $preferences,
        private readonly ?bool $pending = null,
    ) {
        $data = $preferences->toArray();
        if ($pending !== null) {
            $data['pending'] = $pending;
        }
        parent::__construct(new ArrayStruct($data, 'mvx_active_campaign_preferences'));
        $this->setPrivate();
        $this->headers->addCacheControlDirective('no-store');
    }

    public function getPreferences(): CustomerPreferences
    {
        return $this->preferences;
    }

    public function isPending(): bool
    {
        return $this->pending === true;
    }
}
