<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Settings;

/**
 * Status of an ActiveCampaign deal; the API value is the integer.
 */
enum DealStatus: string
{
    case Open = 'open';
    case Won = 'won';
    case Lost = 'lost';

    public function apiValue(): int
    {
        return match ($this) {
            self::Open => 0,
            self::Won => 1,
            self::Lost => 2,
        };
    }
}
