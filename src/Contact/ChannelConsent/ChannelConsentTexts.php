<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Checkbox text of a channel: the merchant's override of the connection settings, else the
 * storefront snippet in the current language. The same text is stored with the consent as proof.
 */
final readonly class ChannelConsentTexts
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    public function text(ChannelConsentSettings $settings, ConsentChannel $channel): string
    {
        return $settings->text($channel) ?? $this->translator->trans('mvx-active-campaign.channelConsent.' . $channel->value . '.label');
    }

    /**
     * @return array<string, string> keyed by channel value, offered channels only
     */
    public function texts(ChannelConsentSettings $settings): array
    {
        $texts = [];
        foreach ($settings->channels as $channel) {
            $texts[$channel->value] = $this->text($settings, $channel);
        }

        return $texts;
    }
}
