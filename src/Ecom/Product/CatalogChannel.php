<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Product;

/**
 * The sales channel view a catalog product is built from: language, currency and its rounding,
 * navigation root and storefront domain. Ids are hex.
 */
final readonly class CatalogChannel
{
    public function __construct(
        public string $salesChannelId,
        public string $languageId,
        public string $currencyIsoCode,
        public int $currencyDecimals,
        public ?string $navigationCategoryId,
        public ?string $baseUrl,
    ) {
    }
}
