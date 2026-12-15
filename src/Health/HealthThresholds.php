<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Health;

/**
 * Limits of the health check: retryable failed records per connection, minutes the oldest queued
 * message may wait (CRITICAL from four times that) and minutes a connection may fail before the
 * check turns CRITICAL (0 = failing connections stay WARNING).
 */
final readonly class HealthThresholds
{
    public const DEFAULT_MAX_FAILED = 100;
    public const DEFAULT_MAX_AGE_MINUTES = 60;
    public const CRITICAL_AGE_FACTOR = 4;

    public function __construct(
        public int $maxFailed = self::DEFAULT_MAX_FAILED,
        public int $maxAgeMinutes = self::DEFAULT_MAX_AGE_MINUTES,
        public int $outageMinutes = 0,
    ) {
    }
}
