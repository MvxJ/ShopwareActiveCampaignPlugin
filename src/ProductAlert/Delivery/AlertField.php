<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Delivery;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Mapping\Field\Remote\FieldRequest;

/**
 * ActiveCampaign contact fields the automation e-mail reads (%SW_ALERT_PRODUCT_NAME% and so on). An
 * e-mail cannot use the event's data, so the product goes into these fields right before the event.
 */
enum AlertField: string
{
    case ProductName = 'SW_ALERT_PRODUCT_NAME';
    case Url = 'SW_ALERT_URL';
    case Image = 'SW_ALERT_IMAGE';
    case Price = 'SW_ALERT_PRICE';
    case OldPrice = 'SW_ALERT_OLD_PRICE';
    case Currency = 'SW_ALERT_CURRENCY';
    case Type = 'SW_ALERT_TYPE';
    case UnsubscribeUrl = 'SW_ALERT_UNSUBSCRIBE_URL';

    public function request(): FieldRequest
    {
        $title = match ($this) {
            self::ProductName => 'Alert: product name',
            self::Url => 'Alert: product URL',
            self::Image => 'Alert: product image',
            self::Price => 'Alert: price',
            self::OldPrice => 'Alert: old price',
            self::Currency => 'Alert: currency',
            self::Type => 'Alert: type',
            self::UnsubscribeUrl => 'Alert: unsubscribe URL',
        };

        return new FieldRequest($title, FieldType::Text, $this->value);
    }
}
