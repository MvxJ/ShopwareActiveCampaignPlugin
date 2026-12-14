<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Tracking;

use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Abuse guard of the tracking beacon, per session: at most 30 events per minute, and the same page
 * (product, category, search term, custom event) at most once per 10 minutes.
 */
final class BeaconThrottle
{
    public const MAX_PER_MINUTE = 30;
    public const REPEAT_SECONDS = 600;
    private const SESSION_KEY = 'mvx_active_campaign_tracking';

    public static function allow(SessionInterface $session, string $key, int $now): bool
    {
        $state = $session->get(self::SESSION_KEY);
        $state = \is_array($state) ? $state : [];
        $windowStart = \is_int($state['start'] ?? null) ? $state['start'] : $now;
        $count = \is_int($state['count'] ?? null) ? $state['count'] : 0;
        /** @var array<string, int> $seen */
        $seen = array_filter(\is_array($state['seen'] ?? null) ? $state['seen'] : [], static fn (mixed $at): bool => \is_int($at) && $at > $now - self::REPEAT_SECONDS);

        if ($now - $windowStart >= 60) {
            $windowStart = $now;
            $count = 0;
        }
        $hash = substr(hash('sha256', $key), 0, 16);
        if ($count >= self::MAX_PER_MINUTE || isset($seen[$hash])) {
            return false;
        }

        $seen[$hash] = $now;
        $session->set(self::SESSION_KEY, ['start' => $windowStart, 'count' => $count + 1, 'seen' => $seen]);

        return true;
    }
}
