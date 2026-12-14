<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Order;

use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomOrderPayload;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomOrderProduct;

/**
 * Turns the `order` section of an e-commerce order or cart payload into the API request.
 */
final class EcomOrderRequest
{
    /**
     * @param array<mixed> $order
     */
    public static function fromPayload(array $order, int $customerId): EcomOrderPayload
    {
        $products = [];
        foreach (\is_array($order['orderProducts'] ?? null) ? $order['orderProducts'] : [] as $product) {
            if (!\is_array($product)) {
                continue;
            }
            $products[] = new EcomOrderProduct(
                self::string($product, 'externalid') ?? '',
                self::string($product, 'name') ?? '',
                self::int($product, 'price') ?? 0,
                self::int($product, 'quantity') ?? 1,
                self::string($product, 'sku'),
                self::string($product, 'category'),
                null,
                self::string($product, 'imageUrl'),
                self::string($product, 'productUrl'),
            );
        }

        $extra = [];
        foreach (['shippingMethod', 'orderDiscounts'] as $key) {
            if (isset($order[$key])) {
                $extra[$key] = $order[$key];
            }
        }

        return new EcomOrderPayload(
            self::int($order, 'connectionid') ?? 0,
            $customerId,
            self::string($order, 'email') ?? '',
            self::int($order, 'totalPrice') ?? 0,
            self::string($order, 'currency') ?? '',
            new \DateTimeImmutable(self::string($order, 'externalCreatedDate') ?? 'now'),
            $products,
            self::string($order, 'externalid'),
            self::string($order, 'externalcheckoutid'),
            self::int($order, 'source') ?? 1,
            ($updated = self::string($order, 'externalUpdatedDate')) === null ? null : new \DateTimeImmutable($updated),
            ($abandoned = self::string($order, 'abandonedDate')) === null ? null : new \DateTimeImmutable($abandoned),
            self::int($order, 'shippingAmount'),
            self::int($order, 'taxAmount'),
            self::int($order, 'discountAmount'),
            self::string($order, 'orderNumber'),
            self::string($order, 'orderUrl'),
            $extra,
        );
    }

    /**
     * @param array<mixed> $data
     */
    private static function string(array $data, string $key): ?string
    {
        return \is_string($data[$key] ?? null) ? $data[$key] : null;
    }

    /**
     * @param array<mixed> $data
     */
    private static function int(array $data, string $key): ?int
    {
        return is_numeric($data[$key] ?? null) ? (int) $data[$key] : null;
    }
}
