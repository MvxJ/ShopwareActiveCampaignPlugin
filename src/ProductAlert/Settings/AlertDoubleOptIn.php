<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Settings;

/**
 * Who confirms an alert by e-mail first: guests only (logged-in customers are known), everyone or
 * nobody.
 */
enum AlertDoubleOptIn: string
{
    case Guests = 'guests';
    case Always = 'always';
    case Never = 'never';

    public function required(bool $loggedIn): bool
    {
        return match ($this) {
            self::Guests => !$loggedIn,
            self::Always => true,
            self::Never => false,
        };
    }
}
