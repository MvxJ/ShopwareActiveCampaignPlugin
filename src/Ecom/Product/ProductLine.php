<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Product;

/**
 * Catalog data of one product for an e-commerce order line, see ProductLineEnricher.
 */
final readonly class ProductLine
{
    public function __construct(
        public ?string $category = null,
        public ?string $imageUrl = null,
        public ?string $productUrl = null,
        public ?string $productNumber = null,
    ) {
    }
}
