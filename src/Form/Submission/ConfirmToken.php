<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Submission;

/**
 * Double opt-in token: 32 random bytes (base64url) go into the e-mail only; the database stores
 * their SHA-256.
 */
final class ConfirmToken
{
    public const VALID_DAYS = 7;

    private function __construct()
    {
    }

    public static function generate(): string
    {
        // CSPRNG; random_bytes() is declared without a return type by random_compat on older Shopware versions
        return rtrim(strtr(base64_encode(openssl_random_pseudo_bytes(32)), '+/', '-_'), '=');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function matches(string $token, ?string $hash): bool
    {
        return $hash !== null && $token !== '' && hash_equals($hash, self::hash($token));
    }
}
