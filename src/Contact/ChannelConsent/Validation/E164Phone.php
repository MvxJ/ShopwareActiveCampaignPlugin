<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent\Validation;

use Symfony\Component\Validator\Constraint;

/**
 * The value (or the fallback when it is empty) is a phone number that can be converted to E.164
 * with the given country.
 */
final class E164Phone extends Constraint
{
    public const INVALID = 'MVX_AC_PHONE_INVALID';

    protected const ERROR_NAMES = [self::INVALID => 'MVX_AC_PHONE_INVALID'];

    public string $message = 'mvx-active-campaign.channelConsent.error.phone';

    public function __construct(
        public ?string $fallback = null,
        public ?string $country = null,
    ) {
        parent::__construct();
    }
}
