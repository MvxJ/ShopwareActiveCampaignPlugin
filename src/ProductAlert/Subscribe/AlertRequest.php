<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Subscribe;

use Mvx\ActiveCampaign\ProductAlert\Alert\AlertSource;
use Mvx\ActiveCampaign\ProductAlert\Alert\AlertType;

/**
 * A subscribe request (Store API body or storefront form), not yet validated against the product.
 */
final readonly class AlertRequest
{
    public function __construct(
        public string $productId,
        public AlertType $type,
        public ?string $email,
        public ?float $targetPrice,
        public bool $marketingConsent,
        public ?string $storefrontUrl,
        public AlertSource $source,
    ) {
    }
}
