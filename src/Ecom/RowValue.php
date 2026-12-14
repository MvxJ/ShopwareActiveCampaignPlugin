<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom;

/**
 * Typed reads of database row values (DBAL returns mixed).
 */
final class RowValue
{
    public static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    public static function nullableString(mixed $value): ?string
    {
        return \is_string($value) ? $value : null;
    }

    public static function float(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    public static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * @return array<mixed>
     */
    public static function json(mixed $value): array
    {
        $decoded = \is_string($value) ? json_decode($value, true) : null;

        return \is_array($decoded) ? $decoded : [];
    }
}
