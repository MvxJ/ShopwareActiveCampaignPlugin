<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Detection;

/**
 * Price drop arithmetic. Percentages are compared on four decimals, so a drop of exactly the
 * threshold counts.
 */
final class PriceDropRule
{
    private function __construct()
    {
    }

    public static function dropPercent(float $reference, float $price): float
    {
        if ($reference <= 0.0) {
            return 0.0;
        }

        return round(($reference - $price) / $reference * 100, 4);
    }

    public static function isDrop(float $reference, float $price, float $thresholdPercent): bool
    {
        return $price < $reference && self::dropPercent($reference, $price) >= round($thresholdPercent, 4);
    }

    /**
     * Whether a subscribed price drop alert is due: below the person's target price when one was
     * given, else at least the threshold below the price at subscription.
     */
    public static function alertDue(?float $priceAtSubscription, ?float $targetPrice, float $price, float $thresholdPercent): bool
    {
        if ($targetPrice !== null) {
            return $price <= $targetPrice;
        }

        return $priceAtSubscription !== null && self::isDrop($priceAtSubscription, $price, $thresholdPercent);
    }
}
