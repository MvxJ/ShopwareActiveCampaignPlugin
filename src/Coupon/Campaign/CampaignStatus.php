<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Campaign;

/**
 * Pool state of a coupon campaign: ok, low (fewer free codes than the low watermark), exhausted (no
 * free code, issuing waits for a refill) or broken (the promotion is missing, inactive, expired, has
 * no individual codes or its code pattern allows no further codes).
 */
enum CampaignStatus: string
{
    case Ok = 'ok';
    case Low = 'low';
    case Exhausted = 'exhausted';
    case Broken = 'broken';

    public function needsAttention(): bool
    {
        return $this === self::Exhausted || $this === self::Broken;
    }
}
