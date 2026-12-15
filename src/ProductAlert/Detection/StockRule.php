<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Detection;

/**
 * When a product counts as in stock: it can be bought in the storefront. Products that are not
 * closeout can always be bought (back orders), so "back in stock" is about closeout products.
 */
final class StockRule
{
    private function __construct()
    {
    }

    public static function inStock(bool $available, int $stock, bool $isCloseout, ?int $minPurchase): bool
    {
        return $available && !($isCloseout && $stock < max(1, $minPurchase ?? 1));
    }
}
