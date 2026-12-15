<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Phone;

/**
 * Turns a phone number as typed by a shopper into E.164 (+48600123456), or null when that is not
 * possible: a number that cannot be normalised is not sent to ActiveCampaign (the raw value stays in
 * Shopware).
 *
 * When the project installed giggsey/libphonenumber-for-php(-lite) its parser and validation are
 * used. Otherwise the built-in rules apply: strip spaces, - . / ( ) and an extension; 00 becomes +;
 * a number with + is kept; a national number gets the calling code of the country (address, then
 * the fallbacks of the caller), drops one trunk prefix (except Italy, San Marino and Vatican City)
 * and is not prefixed twice when it already starts with the calling code. The result must match
 * ^\+[1-9]\d{7,14}$.
 */
final class PhoneNormalizer
{
    public const PATTERN = '/^\+[1-9]\d{7,14}$/';
    private const LIBPHONENUMBER = 'libphonenumber\PhoneNumberUtil';

    public function __construct(
        private readonly bool $useLibphonenumber = true,
    ) {
    }

    public function normalize(?string $raw, ?string $countryIso = null): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }
        $countryIso = $countryIso === null || $countryIso === '' ? null : strtoupper($countryIso);
        if ($this->useLibphonenumber && class_exists(self::LIBPHONENUMBER)) {
            return self::withLibphonenumber($raw, $countryIso);
        }

        $number = preg_replace('/\s*(?:ext\.?|extension|x|#)\s*\d+\s*$/iu', '', trim($raw)) ?? '';
        $number = preg_replace('/[\s\x{00A0}\-.\/()]/u', '', $number) ?? '';
        if (str_starts_with($number, '00')) {
            $number = '+' . substr($number, 2);
        }
        if (preg_match('/^\+?\d+$/', $number) !== 1) {
            return null;
        }
        if (str_starts_with($number, '+')) {
            return self::valid($number);
        }

        $country = CallingCodes::find($countryIso);
        if ($country === null || $countryIso === null) {
            return null;
        }
        $code = $country['code'];
        // the calling code without + (48600123456 for Poland): only when the number is too long to be national
        if (str_starts_with($number, $code) && \strlen($number) > $country['max']
            && \strlen($number) - \strlen($code) >= $country['min'] && \strlen($number) - \strlen($code) <= $country['max'] + 1) {
            $national = substr($number, \strlen($code));
            if (CallingCodes::keepsZero($countryIso) || !str_starts_with($national, '0')) {
                return self::valid('+' . $number);
            }
        }

        $trunk = CallingCodes::trunk($countryIso);
        if (!CallingCodes::keepsZero($countryIso) && str_starts_with($number, $trunk) && \strlen($number) - \strlen($trunk) >= $country['min']) {
            $number = substr($number, \strlen($trunk));
        }
        if (\strlen($number) < $country['min'] || \strlen($number) > $country['max']) {
            return null;
        }

        return self::valid('+' . $code . $number);
    }

    private static function valid(string $number): ?string
    {
        return preg_match(self::PATTERN, $number) === 1 ? $number : null;
    }

    private static function withLibphonenumber(string $raw, ?string $countryIso): ?string
    {
        $instance = [self::LIBPHONENUMBER, 'getInstance'];
        $util = \is_callable($instance) ? $instance() : null;
        if (!\is_object($util)) {
            return null;
        }
        $parse = [$util, 'parse'];
        $isValid = [$util, 'isValidNumber'];
        $format = [$util, 'format'];
        if (!\is_callable($parse) || !\is_callable($isValid) || !\is_callable($format)) {
            return null;
        }
        try {
            $number = $parse($raw, $countryIso ?? 'ZZ');
            if (!\is_object($number) || $isValid($number) !== true) {
                return null;
            }
            // PhoneNumberFormat::E164 = 0
            $formatted = $format($number, 0);
        } catch (\Throwable) {
            return null;
        }

        return \is_string($formatted) ? self::valid($formatted) : null;
    }
}
