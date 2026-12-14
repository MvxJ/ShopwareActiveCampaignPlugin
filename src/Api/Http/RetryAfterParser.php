<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Http;

/**
 * Parses a Retry-After header (delta seconds or HTTP date) into whole seconds between 1 and 300.
 */
final class RetryAfterParser
{
    public const DEFAULT_SECONDS = 1;

    public const MAX_SECONDS = 300;

    public static function parse(?string $header, \DateTimeImmutable $now): int
    {
        $header = trim((string) $header);
        if ($header === '') {
            return self::DEFAULT_SECONDS;
        }

        if (is_numeric($header)) {
            $seconds = (int) ceil((float) $header);
        } else {
            $date = \DateTimeImmutable::createFromFormat(\DATE_RFC7231, $header)
                ?: \DateTimeImmutable::createFromFormat(\DATE_RFC2822, $header);
            if ($date === false) {
                return self::DEFAULT_SECONDS;
            }
            $seconds = $date->getTimestamp() - $now->getTimestamp();
        }

        return max(self::DEFAULT_SECONDS, min(self::MAX_SECONDS, $seconds));
    }
}
