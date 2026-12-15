<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Alert;

/**
 * Kinds of product alerts. The value is also the ActiveCampaign event name (event tracking) that
 * starts the merchant's automation e-mail.
 */
enum AlertType: string
{
    case BackInStock = 'back_in_stock';
    case PriceDrop = 'price_drop';

    public function eventName(): string
    {
        return $this->value;
    }

    /**
     * Tag added to the contact when the alert becomes active (segmentation in ActiveCampaign).
     */
    public function tag(): string
    {
        return match ($this) {
            self::BackInStock => 'sw-alert-back-in-stock',
            self::PriceDrop => 'sw-alert-price-drop',
        };
    }

    /**
     * @return list<string>
     */
    public static function eventNames(): array
    {
        return array_map(static fn (self $type): string => $type->eventName(), self::cases());
    }
}
