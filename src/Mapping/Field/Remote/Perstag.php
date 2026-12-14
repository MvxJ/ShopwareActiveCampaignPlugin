<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Remote;

/**
 * Personalization tags of ActiveCampaign fields: upper case letters, digits and underscores. Fields
 * are matched by them, so a repeated create returns the existing field.
 */
final class Perstag
{
    private const MAX_LENGTH = 64;

    private function __construct()
    {
    }

    public static function normalize(string $value): string
    {
        $ascii = \function_exists('transliterator_transliterate')
            ? (string) transliterator_transliterate('Any-Latin; Latin-ASCII', $value)
            : $value;
        $tag = trim((string) preg_replace('/[^A-Z0-9]+/', '_', mb_strtoupper($ascii)), '_');

        return substr($tag, 0, self::MAX_LENGTH);
    }

    public static function equals(string $a, string $b): bool
    {
        return self::normalize($a) === self::normalize($b) && self::normalize($a) !== '';
    }
}
