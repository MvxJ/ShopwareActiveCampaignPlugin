<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Ecom;

final readonly class EcomOrderProduct
{
    /**
     * @param int $price unit price in cents
     */
    public function __construct(
        public string $externalId,
        public string $name,
        public int $price,
        public int $quantity,
        public ?string $sku = null,
        public ?string $category = null,
        public ?string $description = null,
        public ?string $imageUrl = null,
        public ?string $productUrl = null,
    ) {
    }

    /**
     * @return array<string, string|int>
     */
    public function toArray(): array
    {
        return array_filter([
            'externalid' => $this->externalId,
            'name' => $this->name,
            'price' => $this->price,
            'quantity' => $this->quantity,
            'sku' => $this->sku,
            'category' => $this->category,
            'description' => $this->description,
            'imageUrl' => $this->imageUrl,
            'productUrl' => $this->productUrl,
        ], static fn (string|int|null $value): bool => $value !== null);
    }
}
