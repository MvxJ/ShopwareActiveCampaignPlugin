<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Ecom;

use Mvx\ActiveCampaign\Connection\Entity\EcomCancelledMode;
use Mvx\ActiveCampaign\Ecom\Order\OrderAmounts;
use Mvx\ActiveCampaign\Ecom\Order\OrderStateMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(OrderStateMapper::class)]
#[CoversClass(OrderAmounts::class)]
final class OrderStateMapperTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?string, EcomCancelledMode, ?int}>
     */
    public static function states(): iterable
    {
        foreach ([EcomCancelledMode::Zero, EcomCancelledMode::Delete] as $mode) {
            $cancelled = $mode === EcomCancelledMode::Zero ? 0 : null;
            yield 'open ' . $mode->value => ['open', 'open', $mode, 11900];
            yield 'in progress, paid ' . $mode->value => ['in_progress', 'paid', $mode, 11900];
            yield 'completed ' . $mode->value => ['completed', 'paid', $mode, 11900];
            yield 'no payment ' . $mode->value => ['open', null, $mode, 11900];
            yield 'cancelled order ' . $mode->value => ['cancelled', 'paid', $mode, $cancelled];
            yield 'refunded ' . $mode->value => ['completed', 'refunded', $mode, $cancelled];
            yield 'cancelled payment ' . $mode->value => ['open', 'cancelled', $mode, $cancelled];
            yield 'failed payment ' . $mode->value => ['open', 'failed', $mode, $cancelled];
            yield 'partially refunded ' . $mode->value => ['completed', 'refunded_partially', $mode, 11900 - 2500];
        }
    }

    #[DataProvider('states')]
    public function testStates(string $orderState, ?string $paymentState, EcomCancelledMode $mode, ?int $expectedTotal): void
    {
        $amounts = OrderStateMapper::map($orderState, $paymentState, new OrderAmounts(11900, 1900, 500, 1000), 2500, $mode);

        static::assertSame($expectedTotal, $amounts?->total);
        if ($expectedTotal === 0) {
            static::assertEquals(OrderAmounts::zero(), $amounts, 'tax, shipping and discount are 0 too');
        }
    }

    public function testRefundsNeverMakeTheTotalNegative(): void
    {
        static::assertSame(0, OrderStateMapper::map('completed', 'refunded_partially', new OrderAmounts(1000, 0, 0, 0), 5000, EcomCancelledMode::Zero)?->total);
    }

    /**
     * @return iterable<string, array{float, int}>
     */
    public static function cents(): iterable
    {
        yield 'EUR' => [119.99, 11999];
        yield 'float noise' => [0.1 + 0.2, 30];
        yield 'PLN half up' => [10.005, 1001];
        yield 'JPY (zero decimals, times 100 as well)' => [1500.0, 150000];
        yield 'negative promotion' => [-5.5, -550];
    }

    #[DataProvider('cents')]
    public function testCents(float $value, int $cents): void
    {
        static::assertSame($cents, OrderAmounts::cents($value));
    }

    public function testAmountsOfAGrossOrderWithAPromotion(): void
    {
        $price = ['calculatedTaxes' => [['tax' => 15.97, 'taxRate' => 19.0, 'price' => 100.0], ['tax' => 0.65, 'taxRate' => 7.0, 'price' => 10.0]]];

        $amounts = OrderAmounts::fromOrder(104.99, 4.99, $price, [-10.0, -0.01]);

        static::assertEquals(new OrderAmounts(10499, 1662, 499, 1001), $amounts);
    }
}
