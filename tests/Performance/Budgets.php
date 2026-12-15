<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Performance;

use PHPUnit\Framework\Assert;

/**
 * Budgets of the performance suite, per 1000 records so that they hold for every size, and the
 * metrics file build/perf.json (artifact and job summary of the nightly workflow).
 *
 * Budgets are the values of a green reference run; a run fails at more than TOLERANCE times a
 * budget. Lower a budget when the code gets faster, raise it only with a reason in the commit.
 */
final class Budgets
{
    public const TOLERANCE = 1.5;

    /**
     * Reference run (2026-12-15, dockware 6.7.17.0, PHP 8.2, MySQL 8, production intervals):
     * 10,001 contacts in 43.3 s, reindex 0.78 s, 102 requests, 21,285 queries, peak memory 385 MB,
     * no rate limit violation. The time is dominated by the rate limiter (bulk imports of 250
     * contacts 600 ms apart). Peak memory is absolute and grows with the volume (the in-memory
     * queues keep every envelope): its budget leaves room for the nightly 100,000 contacts.
     */
    public const BUDGETS = [
        'contact_sync' => [
            'seconds_per_1000' => 4.5,
            'reindex_seconds_per_1000' => 0.1,
            'queries_per_1000' => 2200.0,
            'peak_memory_mb' => 1024.0,
        ],
    ];

    /**
     * @param array<string, mixed> $metrics
     */
    public static function record(string $scenario, array $metrics): void
    {
        $file = \dirname(__DIR__, 2) . '/build/perf.json';
        is_dir(\dirname($file)) || mkdir(\dirname($file), 0o777, true);
        $all = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
        $all = \is_array($all) ? $all : [];
        $all[$scenario] = $metrics;
        file_put_contents($file, json_encode($all, \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR) . "\n");
        fwrite(\STDERR, \sprintf("\n%s: %s\n", $scenario, json_encode($metrics, \JSON_THROW_ON_ERROR)));
    }

    /**
     * @param array<string, float|int> $actual
     */
    public static function assertWithin(string $scenario, array $actual): void
    {
        $over = [];
        foreach (self::BUDGETS[$scenario] as $metric => $budget) {
            $value = (float) ($actual[$metric] ?? 0);
            if ($value > $budget * self::TOLERANCE) {
                $over[] = \sprintf('%s %.2f > %.2f (budget %.2f x %.1f)', $metric, $value, $budget * self::TOLERANCE, $budget, self::TOLERANCE);
            }
        }

        Assert::assertSame([], $over, 'Performance budget exceeded for ' . $scenario);
    }
}
