<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Inbox;

/**
 * Hash of a delivery's form data with sorted keys: ActiveCampaign delivers at least once, the same
 * event delivered again has the same hash whatever the order of its fields.
 */
final class DedupeHasher
{
    /**
     * @param array<mixed> $data
     */
    public static function hash(array $data): string
    {
        return hash('sha256', json_encode(self::canonical($data), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private static function canonical(array $data): array
    {
        ksort($data, \SORT_STRING);
        foreach ($data as $key => $value) {
            $data[$key] = \is_array($value) ? self::canonical($value) : (\is_scalar($value) ? (string) $value : null);
        }

        return $data;
    }

    private function __construct()
    {
    }
}
