<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State;

/**
 * Hash of a normalised payload (sha256 hex of canonical JSON). Keys of associative arrays are
 * sorted recursively, the order of lists is kept, 1.0 and 1 differ. Payload builders pass money as
 * integer cents, so float formatting never changes a hash.
 */
final class PayloadHasher
{
    /**
     * @param array<array-key, mixed> $payload
     */
    public function hash(array $payload): string
    {
        return hash('sha256', self::canonicalJson($payload));
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    public static function canonicalJson(array $payload): string
    {
        return json_encode(
            self::normalise($payload),
            \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES,
        );
    }

    private static function normalise(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DateTimeInterface::ATOM);
        }

        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if (!\is_array($value)) {
            return $value;
        }

        $normalised = array_map(self::normalise(...), $value);
        if (array_is_list($normalised)) {
            return $normalised;
        }

        ksort($normalised, \SORT_STRING);

        // Keep associative arrays as JSON objects even when the keys happen to be numeric.
        return (object) $normalised;
    }
}
