<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Delivery;

use Mvx\ActiveCampaign\Privacy\Erasure\EmailHasher;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Minimum time between two alerts of one contact. Both alerts write the same SW_ALERT_* fields, so
 * a second alert waits until ActiveCampaign has sent the first e-mail. Kept in the application cache
 * (keyed e-mail hash, expires with the gap); a lost entry only means an earlier second alert.
 */
final readonly class ContactGap
{
    public function __construct(
        #[Autowire(service: 'cache.app')]
        private CacheItemPoolInterface $cache,
        private EmailHasher $hasher,
    ) {
    }

    /**
     * Seconds the next alert of the contact has to wait (0: send now).
     */
    public function waitSeconds(string $connectionId, string $email, int $gapMinutes, \DateTimeImmutable $now): int
    {
        if ($gapMinutes <= 0) {
            return 0;
        }
        $item = $this->cache->getItem($this->key($connectionId, $email));
        $last = $item->isHit() ? $item->get() : null;
        if (!\is_int($last)) {
            return 0;
        }

        return max(0, $last + $gapMinutes * 60 - $now->getTimestamp());
    }

    public function record(string $connectionId, string $email, int $gapMinutes, \DateTimeImmutable $now): void
    {
        if ($gapMinutes <= 0) {
            return;
        }
        $item = $this->cache->getItem($this->key($connectionId, $email));
        $item->set($now->getTimestamp());
        $item->expiresAfter($gapMinutes * 60);
        $this->cache->save($item);
    }

    private function key(string $connectionId, string $email): string
    {
        return 'mvx_ac_alert_gap_' . hash('sha256', $connectionId . '|' . $this->hasher->hash($email));
    }
}
