<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

/**
 * Current SMS or WhatsApp consent of an address in a sales channel. Ids are hex, dates are UTC
 * strings (Y-m-d H:i:s.v).
 */
final readonly class ChannelConsent
{
    public function __construct(
        public string $salesChannelId,
        public string $email,
        public ?string $customerId,
        public ConsentChannel $channel,
        public ChannelConsentStatus $status,
        public ?string $phone,
        public string $source,
        public ?string $consentText,
        public ?string $textVersion,
        public ?string $grantedAt,
        public ?string $withdrawnAt,
    ) {
    }

    public function isGranted(): bool
    {
        return $this->status === ChannelConsentStatus::Granted;
    }

    /**
     * Date of the last change (YYYY-MM-DD), the value of the SW_*_CONSENT_DATE field.
     */
    public function changedOn(): ?string
    {
        $at = $this->isGranted() ? $this->grantedAt : $this->withdrawnAt;

        return $at === null ? null : substr($at, 0, 10);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'salesChannelId' => $this->salesChannelId,
            'channel' => $this->channel->value,
            'status' => $this->status->value,
            'phone' => $this->phone,
            'source' => $this->source,
            'consentText' => $this->consentText,
            'textVersion' => $this->textVersion,
            'grantedAt' => $this->grantedAt,
            'withdrawnAt' => $this->withdrawnAt,
        ];
    }
}
