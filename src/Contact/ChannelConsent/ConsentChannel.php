<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Mapping\Field\Remote\FieldRequest;

/**
 * Messaging channels with their own consent, separate from the e-mail consent. Each has two
 * ActiveCampaign contact fields (flag "granted" and the date of the last change) and a tag that
 * is added while the consent is granted.
 */
enum ConsentChannel: string
{
    case Sms = 'sms';
    case WhatsApp = 'whatsapp';

    public function flagField(): string
    {
        return match ($this) {
            self::Sms => 'SW_SMS_CONSENT',
            self::WhatsApp => 'SW_WHATSAPP_CONSENT',
        };
    }

    public function dateField(): string
    {
        return $this->flagField() . '_DATE';
    }

    public function tag(): string
    {
        return match ($this) {
            self::Sms => 'sw-sms-consent',
            self::WhatsApp => 'sw-whatsapp-consent',
        };
    }

    /**
     * @return list<FieldRequest>
     */
    public function fieldRequests(): array
    {
        $label = match ($this) {
            self::Sms => 'SMS consent',
            self::WhatsApp => 'WhatsApp consent',
        };

        return [
            new FieldRequest($label, FieldType::Text, $this->flagField()),
            new FieldRequest($label . ' date', FieldType::Date, $this->dateField()),
        ];
    }

    /**
     * @return list<string> personalization tags of every channel field
     */
    public static function perstags(): array
    {
        $tags = [];
        foreach (self::cases() as $channel) {
            $tags[] = $channel->flagField();
            $tags[] = $channel->dateField();
        }

        return $tags;
    }
}
