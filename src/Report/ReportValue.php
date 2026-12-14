<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Report;

/**
 * Typed reads of database and API values (mixed) of the reports.
 */
final class ReportValue
{
    private function __construct()
    {
    }

    public static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    public static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) round((float) $value) : 0;
    }

    public static function float(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
