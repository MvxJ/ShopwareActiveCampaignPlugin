<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Subscribe;

use Mvx\ActiveCampaign\ProductAlert\ProductAlertException;
use Shopware\Core\Framework\RateLimiter\Exception\RateLimitExceededException;
use Shopware\Core\Framework\RateLimiter\RateLimiter;

/**
 * Subscribe limits on Shopware's rate limiter (packages/mvx_active_campaign_rate_limiter.php): per
 * client IP 5 in 10 minutes, per e-mail address 3 per hour.
 */
final readonly class AlertRateLimiter
{
    public const ROUTE_IP = 'mvx_active_campaign_alert';
    public const ROUTE_EMAIL = 'mvx_active_campaign_alert_email';

    public function __construct(
        private RateLimiter $rateLimiter,
    ) {
    }

    public function ensureIpAccepted(?string $ip): void
    {
        $this->ensure(self::ROUTE_IP, hash('sha256', $ip ?? '-'));
    }

    public function ensureEmailAccepted(string $email): void
    {
        $this->ensure(self::ROUTE_EMAIL, hash('sha256', mb_strtolower(trim($email))));
    }

    private function ensure(string $route, string $key): void
    {
        try {
            $this->rateLimiter->ensureAccepted($route, $key);
        } catch (RateLimitExceededException $e) {
            throw ProductAlertException::tooManyRequests($e->getWaitTime());
        }
    }
}
