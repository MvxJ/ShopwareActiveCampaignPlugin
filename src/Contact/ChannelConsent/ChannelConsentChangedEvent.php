<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\ShopwareEvent;

/**
 * Dispatched after an SMS or WhatsApp consent was granted or withdrawn (extension point), before
 * the contact sync is queued. Ids are hex; $phone is the E.164 number of a grant.
 */
final class ChannelConsentChangedEvent implements ShopwareEvent
{
    public function __construct(
        public readonly string $salesChannelId,
        public readonly string $email,
        public readonly ?string $customerId,
        public readonly ConsentChannel $channel,
        public readonly ChannelConsentStatus $status,
        public readonly ?string $phone,
        public readonly string $source,
        private readonly Context $context,
    ) {
    }

    public function getContext(): Context
    {
        return $this->context;
    }
}
