<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Ecom;

/**
 * Body of POST/PUT /ecomOrders. Amounts are in cents. Use $externalCheckoutId (and $abandonedDate)
 * for abandoned carts, $externalId for orders.
 */
final readonly class EcomOrderPayload
{
    /**
     * @param list<EcomOrderProduct> $products
     * @param array<string, mixed> $extra further ecomOrder attributes (e.g. shippingMethod, orderDiscounts)
     */
    public function __construct(
        public int $connectionId,
        public int $customerId,
        public string $email,
        public int $totalPrice,
        public string $currency,
        public \DateTimeInterface $createdAt,
        public array $products,
        public ?string $externalId = null,
        public ?string $externalCheckoutId = null,
        public int $source = 1,
        public ?\DateTimeInterface $updatedAt = null,
        public ?\DateTimeInterface $abandonedDate = null,
        public ?int $shippingAmount = null,
        public ?int $taxAmount = null,
        public ?int $discountAmount = null,
        public ?string $orderNumber = null,
        public ?string $orderUrl = null,
        public array $extra = [],
    ) {
    }

    /**
     * @return array{ecomOrder: array<string, mixed>}
     */
    public function toArray(): array
    {
        $order = array_filter([
            'externalid' => $this->externalId,
            'externalcheckoutid' => $this->externalCheckoutId,
            'source' => $this->source,
            'email' => $this->email,
            'orderProducts' => array_map(static fn (EcomOrderProduct $product): array => $product->toArray(), $this->products),
            'orderUrl' => $this->orderUrl,
            'externalCreatedDate' => $this->createdAt->format(\DATE_ATOM),
            'externalUpdatedDate' => $this->updatedAt?->format(\DATE_ATOM),
            'abandonedDate' => $this->abandonedDate?->format(\DATE_ATOM),
            'shippingAmount' => $this->shippingAmount,
            'taxAmount' => $this->taxAmount,
            'discountAmount' => $this->discountAmount,
            'totalPrice' => $this->totalPrice,
            'currency' => $this->currency,
            'orderNumber' => $this->orderNumber,
            'connectionid' => $this->connectionId,
            'customerid' => $this->customerId,
        ], static fn (mixed $value): bool => $value !== null);

        return ['ecomOrder' => $this->extra + $order];
    }
}
