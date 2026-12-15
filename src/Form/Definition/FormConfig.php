<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Definition;

use Mvx\ActiveCampaign\Contact\ChannelConsent\ConsentChannel;

/**
 * Server-side configuration of a native form element, read from the CMS slot. Lists, tags, the
 * coupon campaign and the automation always come from here, never from the submitted request.
 * $channelConsent (off, sms, sms_whatsapp) adds optional SMS/WhatsApp checkboxes; they need a phone
 * field in the form.
 */
final readonly class FormConfig
{
    /**
     * @param list<FormFieldDefinition> $fields email first
     * @param list<string>              $tags   tag names
     */
    public function __construct(
        public string $slotId,
        public string $elementType,
        public string $connectionId,
        public array $fields,
        public ?int $listId,
        public array $tags,
        public ?int $automationId,
        public bool $consentRequired,
        public string $consentText,
        public string $title,
        public string $buttonText,
        public string $successMessage,
        public FormVisibility $visibility,
        public ?string $couponCampaignId = null,
        public string $channelConsent = 'off',
        public string $smsConsentText = '',
        public string $whatsappConsentText = '',
    ) {
    }

    /**
     * Channels the form asks for (none without a phone field).
     *
     * @return list<ConsentChannel>
     */
    public function consentChannels(): array
    {
        if ($this->field('phone') === null) {
            return [];
        }

        return match ($this->channelConsent) {
            'sms' => [ConsentChannel::Sms],
            'sms_whatsapp' => [ConsentChannel::Sms, ConsentChannel::WhatsApp],
            default => [],
        };
    }

    public function consentChannelText(ConsentChannel $channel): string
    {
        return $channel === ConsentChannel::Sms ? $this->smsConsentText : $this->whatsappConsentText;
    }

    public function field(string $target): ?FormFieldDefinition
    {
        foreach ($this->fields as $field) {
            if ($field->target === $target) {
                return $field;
            }
        }

        return null;
    }
}
