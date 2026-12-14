<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Config;

/**
 * Rules for tag names the plugin manages (tag rules, event tag names).
 */
final class TagName
{
    /**
     * Tag names are stored without the connection prefix; ActiveCampaign tags hold at most 255
     * characters and bulk imports separate tags by commas.
     */
    public static function error(mixed $name): ?string
    {
        if (!\is_string($name) || trim($name) === '' || trim($name) !== $name) {
            return 'The tag name must not be empty or start or end with spaces.';
        }
        if (mb_strlen($name) > 200) {
            return 'The tag name may have at most 200 characters.';
        }
        if (str_contains($name, ',')) {
            return 'The tag name must not contain commas.';
        }

        return null;
    }
}
