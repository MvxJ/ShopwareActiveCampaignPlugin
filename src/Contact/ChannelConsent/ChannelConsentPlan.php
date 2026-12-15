<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;

/**
 * Contact payload parts of one record that come from the phone number and the SMS/WhatsApp
 * consents.
 */
final readonly class ChannelConsentPlan
{
    /**
     * @param array<int, string>        $fieldValues field id => value
     * @param array<array-key, ListStatus> $lists    list id => status
     * @param list<string>              $tags        tags to add
     */
    public function __construct(
        public ?string $phone = null,
        public array $fieldValues = [],
        public array $lists = [],
        public array $tags = [],
    ) {
    }
}
