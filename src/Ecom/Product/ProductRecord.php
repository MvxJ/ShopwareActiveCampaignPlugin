<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Product;

/**
 * What the catalog needs to decide about a product before loading it in a sales channel (one
 * query per batch, ProductRecordLoader). Ids are hex; values are inherited from the parent.
 */
final readonly class ProductRecord
{
    /**
     * @param list<string> $visibleIn    sales channels the product or its parent is visible in
     * @param list<string> $categoryTree categories of the product and their parents
     */
    public function __construct(
        public string $id,
        public ?string $parentId,
        public int $childCount,
        public bool $active,
        public bool $available,
        public array $visibleIn,
        public array $categoryTree,
    ) {
    }
}
