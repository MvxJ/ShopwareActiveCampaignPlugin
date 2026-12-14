<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Consent;

/**
 * Newsletter consent derived from Shopware's newsletter_recipient.status, the consent record of the
 * shop. Only a confirmed (optIn) or direct subscription counts as consent; notSet (double opt-in
 * mail sent, not confirmed yet) never does.
 */
enum NewsletterConsent: string
{
    case Granted = 'granted';
    case Withdrawn = 'withdrawn';
    case None = 'none';

    public static function fromStatus(?string $status): self
    {
        return match ($status) {
            'direct', 'optIn' => self::Granted,
            'optOut' => self::Withdrawn,
            default => self::None,
        };
    }
}
