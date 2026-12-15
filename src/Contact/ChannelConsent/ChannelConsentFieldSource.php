<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Mvx\ActiveCampaign\Privacy\Erasure\AnonymizedFieldSourceInterface;

/**
 * The SW_SMS_CONSENT / SW_WHATSAPP_CONSENT fields (flag and date) are blanked when a contact is
 * anonymised.
 */
final readonly class ChannelConsentFieldSource implements AnonymizedFieldSourceInterface
{
    public function __construct(
        private ChannelConsentFieldProvider $fields,
    ) {
    }

    public function fieldIds(string $connectionId): array
    {
        return array_values($this->fields->known($connectionId));
    }
}
