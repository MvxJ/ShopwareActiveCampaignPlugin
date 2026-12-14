<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Backoff of failed records and operations: after a failure with n earlier failed attempts the next
 * attempt waits delays[n] seconds +-10 %; after the last delay the sync gives up (next_attempt_at NULL).
 */
final readonly class SyncRetryPolicy
{
    private const JITTER = 0.1;

    /** @var list<int> */
    private array $delays;

    /**
     * @param array<int> $delaysSeconds
     */
    public function __construct(
        #[Autowire(param: 'mvx_active_campaign.sync.retry_delays_seconds')]
        array $delaysSeconds,
    ) {
        $this->delays = array_values(array_map(static fn (int $delay): int => max(1, $delay), $delaysSeconds));
    }

    public function maxAttempts(): int
    {
        return \count($this->delays) + 1;
    }

    /**
     * Delay after a failure when $attemptsBefore attempts had already failed before it, or null when
     * the sync gives up.
     */
    public function delaySeconds(int $attemptsBefore): ?int
    {
        $delay = $this->delays[max(0, $attemptsBefore)] ?? null;
        if ($delay === null) {
            return null;
        }

        $jitter = (int) round($delay * self::JITTER);

        return max(1, $delay + random_int(-$jitter, $jitter));
    }

    public function nextAttemptAt(int $attemptsBefore, \DateTimeImmutable $now): ?\DateTimeImmutable
    {
        $delay = $this->delaySeconds($attemptsBefore);

        return $delay === null ? null : $now->add(new \DateInterval('PT' . $delay . 'S'));
    }

    /**
     * Delay of a message requeued after a 429: Retry-After plus up to one second, so that several
     * workers do not hit the account at the same moment.
     */
    public function rateLimitDelayMs(int $retryAfterSeconds): int
    {
        return max(1, $retryAfterSeconds) * 1000 + random_int(0, 1000);
    }
}
