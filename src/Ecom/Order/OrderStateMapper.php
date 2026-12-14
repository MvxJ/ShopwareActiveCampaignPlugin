<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Order;

use Mvx\ActiveCampaign\Connection\Entity\EcomCancelledMode;

/**
 * Maps the order, payment and delivery states to what ActiveCampaign can show; e-commerce orders
 * have no status field:
 *
 *  - open, in progress, paid, shipped, completed: the full amounts;
 *  - cancelled order, or refunded, cancelled or failed payment: amounts 0 (mode zero, the default)
 *    or the order is deleted (mode delete);
 *  - partially refunded payment: the total minus the completed refunds;
 *  - returned delivery: like a refund only when the payment is refunded, else unchanged.
 */
final class OrderStateMapper
{
    public const CANCELLED_PAYMENT_STATES = ['refunded', 'cancelled', 'failed'];

    public static function isCancelled(string $orderState, ?string $paymentState): bool
    {
        return $orderState === 'cancelled' || \in_array($paymentState, self::CANCELLED_PAYMENT_STATES, true);
    }

    /**
     * @param int $refunded completed refunds in cents
     *
     * @return OrderAmounts|null null when the order is to be deleted in ActiveCampaign
     */
    public static function map(string $orderState, ?string $paymentState, OrderAmounts $amounts, int $refunded, EcomCancelledMode $mode): ?OrderAmounts
    {
        if (self::isCancelled($orderState, $paymentState)) {
            return $mode === EcomCancelledMode::Delete ? null : OrderAmounts::zero();
        }
        if ($paymentState === 'refunded_partially') {
            return $amounts->withTotal($amounts->total - $refunded);
        }

        return $amounts;
    }
}
