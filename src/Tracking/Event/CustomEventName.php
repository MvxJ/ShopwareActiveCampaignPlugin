<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Event;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\ProductAlert\Alert\AlertType;

/**
 * Names of custom tracking events (allowlist per connection). ActiveCampaign accepts at most 32
 * characters; names of the event catalog and of the product alerts are reserved, so the storefront can not fake them.
 */
final class CustomEventName
{
    public const MAX_EVENTS = 20;
    private const PATTERN = '/^[a-z0-9_]{1,32}$/';

    private function __construct()
    {
    }

    public static function normalize(string $name): ?string
    {
        $name = strtolower(trim($name));
        if (preg_match(self::PATTERN, $name) !== 1 || BusinessEvent::tryFrom($name) !== null || AlertType::tryFrom($name) !== null) {
            return null;
        }

        return $name;
    }
}
