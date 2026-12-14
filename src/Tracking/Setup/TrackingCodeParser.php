<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Setup;

/**
 * Reads the account id from the site tracking script of the account: setAccount of the current
 * prism snippet (pgo) or of the older diffuser snippet (vgo).
 */
final class TrackingCodeParser
{
    private function __construct()
    {
    }

    public static function accountId(string $code): ?string
    {
        if (preg_match('/[a-z]go\(\s*[\'"]setAccount[\'"]\s*,\s*[\'"]?(\d{1,20})[\'"]?\s*\)/i', $code, $match) !== 1) {
            return null;
        }

        return $match[1];
    }
}
