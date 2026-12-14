<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Validation;

/**
 * Shape of field mapping transformations: an ordered list of
 * {"type": "<name>", "options": {...}} objects ("options" optional).
 */
final class Transformations
{
    private function __construct()
    {
    }

    /**
     * @param array<array-key, mixed> $value
     */
    public static function isValid(array $value): bool
    {
        if (!array_is_list($value)) {
            return false;
        }

        foreach ($value as $transformation) {
            if (!\is_array($transformation) || !\is_string($transformation['type'] ?? null) || $transformation['type'] === '') {
                return false;
            }

            if (array_diff(array_keys($transformation), ['type', 'options']) !== []) {
                return false;
            }

            $options = $transformation['options'] ?? [];
            if (!\is_array($options) || ($options !== [] && array_is_list($options))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Decodes the stored JSON; invalid values yield an empty list.
     *
     * @return list<array{type: string, options?: array<string, mixed>}>
     */
    public static function decode(mixed $json): array
    {
        $value = \is_string($json) ? json_decode($json, true) : null;
        if (!\is_array($value) || !self::isValid($value)) {
            return [];
        }

        /** @var list<array{type: string, options?: array<string, mixed>}> $value */
        return $value;
    }
}
