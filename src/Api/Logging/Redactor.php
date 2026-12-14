<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Logging;

/**
 * Masks personal data and secrets before anything is logged or stored in an exception.
 *
 * - e-mail addresses anywhere in a string: john@example.com -> j***@e***.com
 * - phone numbers in strings and phone fields: all digits but the last two
 * - values of personal or secret keys (at any depth) are masked entirely
 * - the given secrets (API token) are replaced wherever they occur
 */
final class Redactor
{
    private const MASK = '***';

    private const EMAIL_PATTERN = '/([A-Za-z0-9._%+\-])[A-Za-z0-9._%+\-]*@([A-Za-z0-9\-])[A-Za-z0-9.\-]*\.([A-Za-z]{2,})/';

    /** Sequences of at least 7 digits with optional separators, optionally prefixed with "+". */
    private const PHONE_PATTERN = '/(?<![\w.])\+?\d(?:[\s\-().\/]*\d){6,}(?![\w.])/';

    /** Keys whose values are masked completely (compared lowercase, without "_" and "-"). */
    private const SECRET_KEYS = ['token', 'apitoken', 'apikey', 'password', 'secret', 'authorization'];

    private const PERSONAL_KEYS = ['firstname', 'lastname', 'name', 'fullname', 'street', 'zipcode', 'zip', 'postcode', 'ip', 'ipaddress', 'birthday', 'dateofbirth'];

    private const EMAIL_KEYS = ['email', 'emailaddress'];

    private const PHONE_KEYS = ['phone', 'phonenumber', 'mobile'];

    /**
     * @param list<string> $secrets literal values to remove (e.g. the API token)
     */
    public function redact(mixed $value, array $secrets = []): mixed
    {
        return $this->redactValue($value, null, $secrets);
    }

    /**
     * @param list<string> $secrets
     */
    public function redactString(string $value, array $secrets = []): string
    {
        foreach ($secrets as $secret) {
            if ($secret !== '') {
                $value = str_replace($secret, self::MASK, $value);
            }
        }

        $value = (string) preg_replace_callback(
            self::EMAIL_PATTERN,
            static fn (array $match): string => $match[1] . '***@' . $match[2] . '***.' . $match[3],
            $value,
        );

        return (string) preg_replace_callback(
            self::PHONE_PATTERN,
            fn (array $match): string => $this->maskPhone($match[0]),
            $value,
        );
    }

    /**
     * @param list<string> $secrets
     */
    private function redactValue(mixed $value, ?string $key, array $secrets): mixed
    {
        $normalizedKey = $key === null ? null : str_replace(['_', '-'], '', strtolower($key));

        if (\is_array($value)) {
            $redacted = [];
            foreach ($value as $childKey => $child) {
                $redacted[$childKey] = $this->redactValue(
                    $child,
                    \is_string($childKey) ? $childKey : $key,
                    $secrets,
                );
            }

            return $redacted;
        }

        if ($value === null || \is_bool($value)) {
            return $value;
        }

        if ($normalizedKey !== null) {
            if (\in_array($normalizedKey, self::SECRET_KEYS, true) || str_ends_with($normalizedKey, 'token')) {
                return self::MASK;
            }

            if (\in_array($normalizedKey, self::PERSONAL_KEYS, true) || str_starts_with($normalizedKey, 'address')) {
                return self::MASK;
            }

            if (\in_array($normalizedKey, self::PHONE_KEYS, true) && (\is_string($value) || \is_int($value))) {
                return $this->maskPhone((string) $value);
            }

            if (\in_array($normalizedKey, self::EMAIL_KEYS, true) && \is_string($value) && !str_contains($value, '@')) {
                return self::MASK;
            }
        }

        return \is_string($value) ? $this->redactString($value, $secrets) : $value;
    }

    private function maskPhone(string $phone): string
    {
        $digits = (string) preg_replace('/\D/', '', $phone);
        if (\strlen($digits) <= 2) {
            return self::MASK;
        }

        return str_repeat('*', \strlen($digits) - 2) . substr($digits, -2);
    }
}
