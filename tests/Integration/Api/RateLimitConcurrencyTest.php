<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Api;

use Mvx\ActiveCampaign\Api\RateLimit\AccountRateLimiter;
use Mvx\ActiveCampaign\Tests\Unit\Api\RateLimit\AccountRateLimiterTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Five worker processes share one filesystem cache and flock store, as workers on one host do
 * with the default cache.app. Together they must stay below 5 requests in any rolling second.
 * Takes about 10 seconds. Does not need the shop kernel.
 *
 * The limiter reserves slots 250 ms apart; a worker then sleeps until its slot and sends. The
 * recorded send times include the scheduler's wake-up delay: on a loaded machine one late request
 * lands next to the following on-time ones and a rolling second counts 6 sends, although no two
 * slots were closer than 250 ms. The burst check therefore uses a 900 ms window (4 on-time slots
 * fit, so one late request is tolerated); workers that share slots still fail it. For the same
 * reason the total duration may fall short of (n - 1) * 250 ms by one interval when the first
 * request is late.
 */
#[CoversClass(AccountRateLimiter::class)]
#[Group('timing')]
final class RateLimitConcurrencyTest extends TestCase
{
    private const WORKERS = 5;

    private const REQUESTS_PER_WORKER = 8;

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/mvx-ac-rate-limit-' . bin2hex(random_bytes(4));
        (new Filesystem())->mkdir([$this->dir . '/cache', $this->dir . '/lock']);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testParallelWorkersShareTheAccountLimit(): void
    {
        $timesFile = $this->dir . '/times.txt';
        $processes = [];
        for ($i = 0; $i < self::WORKERS; ++$i) {
            $process = new Process([
                \PHP_BINARY,
                __DIR__ . '/bin/worker.php',
                $this->dir . '/cache',
                $this->dir . '/lock',
                $timesFile,
                (string) self::REQUESTS_PER_WORKER,
            ]);
            $process->setTimeout(120);
            $process->start();
            $processes[] = $process;
        }

        foreach ($processes as $process) {
            $process->wait();
            static::assertTrue($process->isSuccessful(), $process->getErrorOutput() . $process->getOutput());
        }

        $times = array_map('floatval', file($timesFile, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) ?: []);
        sort($times);
        $total = self::WORKERS * self::REQUESTS_PER_WORKER;

        static::assertCount($total, $times);
        static::assertLessThanOrEqual(5, AccountRateLimiterTest::maxPerWindow($times, 0.9), 'more than 5 requests within 900 ms');
        // 4 req/s steady: n requests need at least (n - 1) * 250 ms from the first slot to the last. The
        // first send may itself be late (see above), so one interval of tolerance.
        static::assertGreaterThanOrEqual(($total - 2) * 0.25, end($times) - $times[0]);
    }
}
