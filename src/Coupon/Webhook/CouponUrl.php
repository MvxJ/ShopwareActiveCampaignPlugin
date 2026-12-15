<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Webhook;

/**
 * URL of the coupon endpoint for the webhook action of an automation:
 * <base>/api/mvx-active-campaign/coupon/<connection id>/<webhook token>/<campaign key>. It shares
 * the connection's webhook token: rotating the token (webhook refresh) changes these URLs too.
 */
final class CouponUrl
{
    public const PATH = '/mvx-active-campaign/coupon/';

    private function __construct()
    {
    }

    public static function build(string $baseUrl, string $connectionId, #[\SensitiveParameter] string $token, string $campaignKey): string
    {
        return rtrim($baseUrl, '/') . '/api' . self::PATH . strtolower($connectionId) . '/' . $token . '/' . $campaignKey;
    }

    /**
     * The URL without its token, for viewers of the administration.
     */
    public static function masked(string $url): string
    {
        return (string) preg_replace('#(' . preg_quote(self::PATH, '#') . '[0-9a-f]{32}/)[^/]+/#i', '$1***/', $url);
    }
}
