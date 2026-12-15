<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Delivery;

/**
 * Values of the SW_ALERT_* fields for one delivery.
 */
final readonly class AlertContent
{
    public function __construct(
        public string $productName,
        public string $productNumber,
        public string $url,
        public string $image,
        public string $price,
        public string $oldPrice,
        public string $currency,
        public string $type,
        public string $unsubscribeUrl,
    ) {
    }

    /**
     * @return array<string, string> by AlertField value (personalization tag)
     */
    public function fields(): array
    {
        return [
            AlertField::ProductName->value => $this->productName,
            AlertField::Url->value => $this->url,
            AlertField::Image->value => $this->image,
            AlertField::Price->value => $this->price,
            AlertField::OldPrice->value => $this->oldPrice,
            AlertField::Currency->value => $this->currency,
            AlertField::Type->value => $this->type,
            AlertField::UnsubscribeUrl->value => $this->unsubscribeUrl,
        ];
    }

    public static function formatPrice(?float $price): string
    {
        return $price === null ? '' : number_format($price, 2, '.', '');
    }
}
