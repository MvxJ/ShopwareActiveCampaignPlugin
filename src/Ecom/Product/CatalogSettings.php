<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Product;

/**
 * Product catalog options of one connection, read by its id. Ids are hex.
 */
final readonly class CatalogSettings
{
    /**
     * @param list<string> $salesChannelIds assigned sales channels, ordered by creation (deterministic)
     * @param list<string> $categoryIds     the catalog contains products in these categories or below; empty: all
     */
    public function __construct(
        public ?int $deepDataConnectionId = null,
        public array $salesChannelIds = [],
        public ?string $catalogSalesChannelId = null,
        public array $categoryIds = [],
        public bool $onlyAvailable = false,
    ) {
    }

    /**
     * The sales channel a product is sent from: the configured catalog channel when the product is
     * visible there, else the first assigned channel it is visible in; null when it is visible in none.
     *
     * @param list<string> $visibleIn sales channels the product (or its parent) is visible in
     */
    public function channelFor(array $visibleIn): ?string
    {
        if ($this->catalogSalesChannelId !== null && \in_array($this->catalogSalesChannelId, $visibleIn, true)) {
            return $this->catalogSalesChannelId;
        }
        foreach ($this->salesChannelIds as $salesChannelId) {
            if (\in_array($salesChannelId, $visibleIn, true)) {
                return $salesChannelId;
            }
        }

        return null;
    }

    /**
     * Channel of records that are not visible anywhere (hidden payloads), for the module gate.
     */
    public function defaultChannel(): ?string
    {
        if ($this->catalogSalesChannelId !== null && \in_array($this->catalogSalesChannelId, $this->salesChannelIds, true)) {
            return $this->catalogSalesChannelId;
        }

        return $this->salesChannelIds[0] ?? null;
    }

    /**
     * @param list<string> $categoryTree the product's categories and their parents
     */
    public function matchesCategories(array $categoryTree): bool
    {
        return $this->categoryIds === [] || array_intersect($this->categoryIds, $categoryTree) !== [];
    }
}
