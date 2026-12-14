<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Account;

/**
 * Identity of a company: `vat:<VAT id without spaces, dots and dashes, upper case>` when a VAT id is
 * known, else `name:<name in lower case, trimmed, inner whitespace collapsed>`. Customers with the
 * same key share one ActiveCampaign account.
 */
final class AccountKey
{
    private function __construct()
    {
    }

    public static function of(string $name, ?string $vatId): string
    {
        $vat = $vatId === null ? '' : strtoupper((string) preg_replace('/[\s.\-]+/u', '', $vatId));
        if ($vat !== '') {
            return mb_substr('vat:' . $vat, 0, 191);
        }

        return mb_substr('name:' . self::normalizeName($name), 0, 191);
    }

    public static function normalizeName(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }
}
