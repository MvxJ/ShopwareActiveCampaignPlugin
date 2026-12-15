<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Phone;

/**
 * Country calling codes with the length range of national significant numbers (without trunk
 * prefix) for the countries the plugin normalises without libphonenumber: EU/EEA, CH, GB, North
 * America, Australia and a few more. Ranges are deliberately generous; they only catch numbers that
 * are clearly too short or too long and tell a national number from one that already starts with
 * the calling code.
 */
final class CallingCodes
{
    /** @var array<string, array{0: string, 1: int, 2: int}> ISO => [calling code, min, max] */
    private const CODES = [
        'AD' => ['376', 6, 9], 'AE' => ['971', 8, 9], 'AL' => ['355', 8, 9], 'AT' => ['43', 4, 13],
        'AU' => ['61', 9, 9], 'BA' => ['387', 8, 8], 'BE' => ['32', 8, 9], 'BG' => ['359', 7, 9],
        'BR' => ['55', 10, 11], 'BY' => ['375', 9, 9], 'CA' => ['1', 10, 10], 'CH' => ['41', 9, 9],
        'CN' => ['86', 10, 11], 'CY' => ['357', 8, 8], 'CZ' => ['420', 9, 9], 'DE' => ['49', 6, 13],
        'DK' => ['45', 8, 8], 'EE' => ['372', 7, 8], 'ES' => ['34', 9, 9], 'FI' => ['358', 5, 12],
        'FR' => ['33', 9, 9], 'GB' => ['44', 9, 10], 'GE' => ['995', 9, 9], 'GR' => ['30', 10, 10],
        'HK' => ['852', 8, 8], 'HR' => ['385', 8, 9], 'HU' => ['36', 8, 9], 'IE' => ['353', 7, 9],
        'IL' => ['972', 8, 9], 'IN' => ['91', 10, 10], 'IS' => ['354', 7, 9], 'IT' => ['39', 6, 11],
        'JP' => ['81', 9, 10], 'KR' => ['82', 8, 10], 'KZ' => ['7', 10, 10], 'LI' => ['423', 7, 9],
        'LT' => ['370', 8, 8], 'LU' => ['352', 4, 11], 'LV' => ['371', 8, 8], 'MC' => ['377', 8, 9],
        'MD' => ['373', 8, 8], 'ME' => ['382', 8, 8], 'MK' => ['389', 8, 8], 'MT' => ['356', 8, 8],
        'MX' => ['52', 10, 10], 'NL' => ['31', 9, 9], 'NO' => ['47', 8, 8], 'NZ' => ['64', 8, 10],
        'PL' => ['48', 9, 9], 'PT' => ['351', 9, 9], 'RO' => ['40', 9, 9], 'RS' => ['381', 8, 9],
        'RU' => ['7', 10, 10], 'SE' => ['46', 7, 10], 'SG' => ['65', 8, 8], 'SI' => ['386', 8, 8],
        'SK' => ['421', 9, 9], 'SM' => ['378', 6, 10], 'TR' => ['90', 10, 10], 'UA' => ['380', 9, 9],
        'US' => ['1', 10, 10], 'VA' => ['39', 6, 11], 'ZA' => ['27', 9, 9],
    ];

    /** Countries whose national numbers keep their leading 0 after the calling code. */
    private const KEEP_ZERO = ['IT', 'SM', 'VA'];

    /** Trunk prefixes other than a single 0. */
    private const TRUNK = ['US' => '1', 'CA' => '1', 'RU' => '8', 'KZ' => '8', 'BY' => '80', 'HU' => '06', 'LT' => '8'];

    private function __construct()
    {
    }

    /**
     * @return array{code: string, min: int, max: int}|null
     */
    public static function find(?string $iso): ?array
    {
        $entry = $iso === null ? null : (self::CODES[strtoupper($iso)] ?? null);

        return $entry === null ? null : ['code' => $entry[0], 'min' => $entry[1], 'max' => $entry[2]];
    }

    public static function keepsZero(string $iso): bool
    {
        return \in_array(strtoupper($iso), self::KEEP_ZERO, true);
    }

    public static function trunk(string $iso): string
    {
        return self::TRUNK[strtoupper($iso)] ?? '0';
    }

    public static function isKnown(?string $iso): bool
    {
        return $iso !== null && isset(self::CODES[strtoupper($iso)]);
    }
}
