<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Reconcile;

use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomOrder;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationItem;

/**
 * Matches e-commerce orders of the previous integration with Shopware orders, in this order: the
 * external id is the order id (hex or UUID), the external id is the order number, the `orderNumber`
 * attribute is the order number. More than one Shopware order, or another e-mail address than the
 * order's, is a conflict. Pure: the Shopware orders are looked up by ShopRecords::ordersByKeys().
 */
final class OrderMatcher
{
    public const BY_ID = 'id';
    public const BY_NUMBER = 'external_id_number';
    public const BY_FIELD = 'order_number';

    public const REASON_AMBIGUOUS = 'ambiguous';
    public const REASON_EMAIL = 'email_mismatch';

    /**
     * Keys to look up for a page of orders.
     *
     * @param iterable<EcomOrder> $orders
     *
     * @return list<string>
     */
    public static function keys(iterable $orders): array
    {
        $keys = [];
        foreach ($orders as $order) {
            $keys[] = $order->externalId;
            $keys[] = self::orderNumber($order);
        }

        return array_values(array_unique(array_filter($keys, static fn (string $key): bool => $key !== '')));
    }

    /**
     * @param iterable<EcomOrder>                                       $orders
     * @param list<array{id: string, orderNumber: string, email: string}> $shopOrders
     *
     * @return list<MigrationItem>
     */
    public static function match(iterable $orders, array $shopOrders): array
    {
        $byId = [];
        $byNumber = [];
        foreach ($shopOrders as $shopOrder) {
            $byId[$shopOrder['id']] = $shopOrder;
            $byNumber[$shopOrder['orderNumber']][] = $shopOrder;
        }

        $items = [];
        foreach ($orders as $order) {
            $hex = strtolower(str_replace('-', '', $order->externalId));
            $number = self::orderNumber($order);
            [$candidates, $by] = match (true) {
                isset($byId[$hex]) => [[$byId[$hex]], self::BY_ID],
                $order->externalId !== '' && isset($byNumber[$order->externalId]) => [$byNumber[$order->externalId], self::BY_NUMBER],
                $number !== '' && isset($byNumber[$number]) => [$byNumber[$number], self::BY_FIELD],
                default => [[], null],
            };
            $email = ShopRecords::normalise($order->email);
            $reason = match (true) {
                \count($candidates) > 1 => self::REASON_AMBIGUOUS,
                $candidates !== [] && $email !== '' && $candidates[0]['email'] !== '' && $candidates[0]['email'] !== $email => self::REASON_EMAIL,
                default => null,
            };
            $outcome = match (true) {
                $candidates === [] => MigrationItem::AC_ONLY,
                $reason !== null => MigrationItem::CONFLICT,
                default => MigrationItem::MATCHED,
            };
            $detail = ['legacyExternalId' => $order->externalId, 'customerId' => $order->customerId, 'matchedBy' => $by];
            if ($reason !== null) {
                $detail['reason'] = $reason;
            }
            $items[] = new MigrationItem(
                MigrationItem::KIND_ORDER,
                $outcome,
                (string) $order->id,
                $email === '' ? null : $email,
                \count($candidates) === 1 ? $candidates[0]['id'] : null,
                \count($candidates) === 1 ? $candidates[0]['orderNumber'] : ($number !== '' ? $number : null),
                (string) $order->id,
                $detail,
            );
        }

        return $items;
    }

    private static function orderNumber(EcomOrder $order): string
    {
        $number = $order->raw['orderNumber'] ?? null;

        return \is_scalar($number) ? trim((string) $number) : '';
    }
}
