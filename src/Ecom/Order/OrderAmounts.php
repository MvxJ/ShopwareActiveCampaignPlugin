<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Order;

/**
 * Amounts of an e-commerce order in the order's currency, as ActiveCampaign "cents": the value
 * times 100, rounded, for every currency.
 *
 * @todo sandbox: whether ActiveCampaign expects zero-decimal currencies (JPY) times 100 as well
 */
final readonly class OrderAmounts
{
    public function __construct(
        public int $total,
        public int $tax,
        public int $shipping,
        public int $discount,
    ) {
    }

    public static function cents(float|int|string|null $value): int
    {
        return (int) round((float) $value * 100);
    }

    /**
     * @param array<mixed> $price      order.price (CartPrice JSON)
     * @param list<float>  $promotions total prices of the promotion lines (negative)
     */
    public static function fromOrder(float $amountTotal, float $shippingTotal, array $price, array $promotions): self
    {
        $tax = 0.0;
        foreach (\is_array($price['calculatedTaxes'] ?? null) ? $price['calculatedTaxes'] : [] as $calculatedTax) {
            $tax += \is_array($calculatedTax) && is_numeric($calculatedTax['tax'] ?? null) ? (float) $calculatedTax['tax'] : 0.0;
        }

        return new self(self::cents($amountTotal), self::cents($tax), self::cents($shippingTotal), abs(self::cents(array_sum($promotions))));
    }

    public function withTotal(int $total): self
    {
        return new self(max(0, $total), $this->tax, $this->shipping, $this->discount);
    }

    public static function zero(): self
    {
        return new self(0, 0, 0, 0);
    }
}
