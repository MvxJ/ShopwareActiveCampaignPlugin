<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Security;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Counts failed webhook authentications per client IP and minute. Above the limit further requests
 * of the IP are refused before the token is checked. Valid requests are never throttled:
 * ActiveCampaign does not retry, a refused delivery would be lost.
 */
final readonly class FailedAuthThrottle
{
    public const LIMIT_PER_MINUTE = 30;

    public function __construct(
        #[Autowire(service: 'cache.mvx_active_campaign.rate_limiter')]
        private CacheItemPoolInterface $pool,
    ) {
    }

    public function isBlocked(?string $ip): bool
    {
        $item = $this->pool->getItem(self::key($ip));
        $count = $item->isHit() ? $item->get() : 0;

        return \is_int($count) && $count >= self::LIMIT_PER_MINUTE;
    }

    public function fail(?string $ip): void
    {
        $item = $this->pool->getItem(self::key($ip));
        $count = $item->isHit() ? $item->get() : 0;
        $item->set((\is_int($count) ? $count : 0) + 1);
        $item->expiresAfter(60);
        $this->pool->save($item);
    }

    private static function key(?string $ip): string
    {
        return 'webhook_auth_' . hash('xxh128', ($ip ?? '-') . '|' . intdiv(time(), 60));
    }
}
