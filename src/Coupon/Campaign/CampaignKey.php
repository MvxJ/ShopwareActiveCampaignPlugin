<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Campaign;

/**
 * The key of a coupon campaign ("welcome", "win-back"): lower case a-z, 0-9, "-" and "_", at most
 * 32 characters, unique per connection. It is part of the automation webhook URL and names the
 * ActiveCampaign field (SW_COUPON_<KEY>) and the default tag of redeemed codes.
 */
final class CampaignKey
{
    public const MAX_LENGTH = 32;
    public const FIELD_PREFIX = 'SW_COUPON_';

    private function __construct()
    {
    }

    public static function normalize(string $value): ?string
    {
        $key = trim((string) preg_replace('/[^a-z0-9_-]+/', '-', mb_strtolower(trim($value))), '-_');

        return $key === '' || \strlen($key) > self::MAX_LENGTH ? null : $key;
    }

    public static function isValid(string $value): bool
    {
        return preg_match('/^[a-z0-9](?:[a-z0-9_-]{0,30}[a-z0-9])?$/', $value) === 1;
    }

    /**
     * Personalization tag of the campaign's field: SW_COUPON_WELCOME, used in e-mails as %SW_COUPON_WELCOME%.
     */
    public static function fieldPerstag(string $key): string
    {
        return self::FIELD_PREFIX . strtoupper(str_replace('-', '_', $key));
    }

    public static function defaultRedeemedTag(string $key): string
    {
        return 'coupon-redeemed-' . $key;
    }
}
