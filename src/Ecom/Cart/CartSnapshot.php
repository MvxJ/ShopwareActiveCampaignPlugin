<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Cart;

use Mvx\ActiveCampaign\Ecom\Order\OrderAmounts;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;

/**
 * What is kept of a cart: its top-level product lines (product id of the variant, quantity, unit
 * price in cents, label), the total in cents and the currency. Everything else (promotions,
 * addresses, shipping) is recalculated when the cart is recovered.
 */
final class CartSnapshot
{
    /**
     * @return array{lines: list<array{productId: string, quantity: int, unitPrice: int, label: string}>, totalPrice: int, currency: string}|null null for a cart without products
     */
    public static function fromCart(Cart $cart, string $currencyIso): ?array
    {
        $lines = [];
        foreach ($cart->getLineItems() as $item) {
            if ($item->getType() !== LineItem::PRODUCT_LINE_ITEM_TYPE || $item->getReferencedId() === null) {
                continue;
            }
            $lines[] = [
                'productId' => $item->getReferencedId(),
                'quantity' => $item->getQuantity(),
                'unitPrice' => OrderAmounts::cents($item->getPrice()?->getUnitPrice() ?? 0.0),
                'label' => (string) $item->getLabel(),
            ];
        }
        if ($lines === []) {
            return null;
        }

        return ['lines' => $lines, 'totalPrice' => OrderAmounts::cents($cart->getPrice()->getTotalPrice()), 'currency' => $currencyIso];
    }
}
