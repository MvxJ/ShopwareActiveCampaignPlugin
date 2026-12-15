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
    public function __construct(CustomerPreferences $preferences, ?bool $pending = null)
    {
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
        $lists = $this->object->get('lists');
        $newsletter = $this->object->get('newsletter');
        $status = \is_array($newsletter) && \is_string($newsletter['status'] ?? null) ? $newsletter['status'] : null;

        /** @var list<array{listId: string, label: string, description: ?string, status: string, syncing: bool}> $lists */
        return new CustomerPreferences(\is_array($lists) ? $lists : [], $status, $this->object->get('doubleOptIn') === true);
    }

    public function isPending(): bool
    {
        return $this->object->get('pending') === true;
    }
}
