<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Detection;

/**
 * Availability and price of a product as the storefront shows it now (anonymous visitor, default
 * customer group). Products the channel does not show are not in stock and have no price.
 */
final readonly class Observation
{
    public function __construct(
        public bool $inStock,
        public ?float $price,
    ) {
    }
}
