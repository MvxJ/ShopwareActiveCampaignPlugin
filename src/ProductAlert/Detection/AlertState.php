<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Detection;

/**
 * Last seen availability and price of a product in a sales channel and currency. The reference
 * price is the base of the wishlist price drop: it follows rises and is only lowered by a reported
 * drop, so several small cuts add up.
 */
final readonly class AlertState
{
    public function __construct(
        public string $productId,
        public string $salesChannelId,
        public string $currencyId,
        public bool $available,
        public ?float $referencePrice,
        public ?float $lastPrice,
        public ?\DateTimeImmutable $availableSince,
        public ?\DateTimeImmutable $lastBackInStockAt,
    ) {
    }
}
