<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Detection;

/**
 * Result of comparing a new observation with the stored state.
 *
 *  - backInStock: the product just became available; the settle message decides later;
 *  - priceChanged: the price differs from the last seen one (subscribed alerts are checked);
 *  - wishlistReference: the reference price a drop of at least the threshold was measured from
 *    (wishlists are notified), else null.
 */
final readonly class Transition
{
    public function __construct(
        public AlertState $state,
        public bool $backInStock,
        public bool $priceChanged,
        public ?float $wishlistReference,
    ) {
    }

    public static function evaluate(?AlertState $previous, string $productId, string $salesChannelId, string $currencyId, Observation $now, float $thresholdPercent, \DateTimeImmutable $at): self
    {
        if ($previous === null) {
            // first sight: the baseline, nothing to report
            return new self(
                new AlertState($productId, $salesChannelId, $currencyId, $now->inStock, $now->price, $now->price, $now->inStock ? $at : null, null),
                false,
                false,
                null,
            );
        }

        $backInStock = !$previous->available && $now->inStock;
        $availableSince = $now->inStock ? ($backInStock ? $at : $previous->availableSince) : null;

        $price = $now->price;
        $reference = $previous->referencePrice ?? $price;
        $priceChanged = $price !== null && ($previous->lastPrice === null || abs($price - $previous->lastPrice) >= 0.00005);
        $wishlistReference = null;
        if ($price !== null && $reference !== null) {
            if ($price > $reference) {
                $reference = $price;
            } elseif ($now->inStock && PriceDropRule::isDrop($reference, $price, $thresholdPercent)) {
                $wishlistReference = $reference;
                $reference = $price;
            }
        }

        return new self(
            new AlertState($productId, $salesChannelId, $currencyId, $now->inStock, $reference, $price ?? $previous->lastPrice, $availableSince, $previous->lastBackInStockAt),
            $backInStock,
            $priceChanged || ($backInStock && $price !== null),
            $wishlistReference,
        );
    }
}
