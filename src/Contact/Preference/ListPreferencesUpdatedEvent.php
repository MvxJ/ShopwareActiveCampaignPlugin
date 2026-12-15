<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Preference;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\ShopwareEvent;

/**
 * Dispatched after list preferences of an address were stored (account page, Store API, signup).
 */
final class ListPreferencesUpdatedEvent implements ShopwareEvent
{
    /**
     * @param array<string, ListPreferenceStatus> $statuses keyed by list id
     */
    public function __construct(
        public readonly string $connectionId,
        public readonly string $salesChannelId,
        public readonly string $email,
        public readonly ?string $customerId,
        public readonly array $statuses,
        public readonly PreferenceSource $source,
        private readonly Context $context,
    ) {
    }

    public function getContext(): Context
    {
        return $this->context;
    }
}
