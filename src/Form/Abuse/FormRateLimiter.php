<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Abuse;

use Mvx\ActiveCampaign\Form\FormException;
use Shopware\Core\Framework\RateLimiter\Exception\RateLimitExceededException;
use Shopware\Core\Framework\RateLimiter\RateLimiter;

/**
 * Submit limits on Shopware's rate limiter (config in packages/mvx_active_campaign_rate_limiter.php):
 * per client IP and form element, and per e-mail address.
 */
final readonly class FormRateLimiter
{
    public const ROUTE_IP = 'mvx_active_campaign_form';
    public const ROUTE_EMAIL = 'mvx_active_campaign_form_email';

    public function __construct(
        private RateLimiter $rateLimiter,
    ) {
    }

    public function ensureIpAccepted(?string $ip, string $slotId): void
    {
        $this->ensure(self::ROUTE_IP, hash('sha256', ($ip ?? '-') . '|' . $slotId));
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
            throw FormException::tooManyRequests($e->getWaitTime());
        }
    }
}
