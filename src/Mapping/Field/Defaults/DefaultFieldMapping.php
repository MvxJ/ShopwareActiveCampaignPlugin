<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Defaults;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Mapping\Field\SourceType;

/**
 * The default field mappings of a new connection: an ActiveCampaign field (found by its
 * personalization tag or created) and the mapping from a Shopware source.
 */
final readonly class DefaultFieldMapping
{
    public function __construct(
        public string $perstag,
        public string $title,
        public FieldType $type,
        public SourceType $sourceType,
        public string $sourcePath,
    ) {
    }

    /**
     * Money as number (decimal in the default currency); a currency field only when the merchant
     * maps to an existing one.
     *
     * @return list<self>
     */
    public static function all(): array
    {
        return [
            new self('SW_SALES_CHANNEL', 'Shopware sales channel', FieldType::Text, SourceType::Context, 'context.salesChannelName'),
            new self('SW_LANGUAGE', 'Shopware language', FieldType::Text, SourceType::Context, 'context.languageLocale'),
            new self('SW_CUSTOMER_GROUP', 'Shopware customer group', FieldType::Text, SourceType::Field, 'customer.group'),
            new self('SW_CUSTOMER_NUMBER', 'Shopware customer number', FieldType::Text, SourceType::Field, 'customer.customerNumber'),
            new self('SW_BIRTHDAY', 'Shopware birthday', FieldType::Date, SourceType::Field, 'customer.birthday'),
            new self('SW_ORDER_COUNT', 'Shopware order count', FieldType::Number, SourceType::Aggregate, 'aggregate.orderCount'),
            new self('SW_LIFETIME_VALUE', 'Shopware lifetime value', FieldType::Number, SourceType::Aggregate, 'aggregate.lifetimeValue'),
            new self('SW_AVERAGE_ORDER_VALUE', 'Shopware average order value', FieldType::Number, SourceType::Aggregate, 'aggregate.averageOrderValue'),
            new self('SW_LAST_ORDER_DATE', 'Shopware last order date', FieldType::Date, SourceType::Aggregate, 'aggregate.lastOrderDate'),
            new self('SW_STOREFRONT_URL', 'Shopware storefront URL', FieldType::Text, SourceType::Context, 'context.storefrontUrl'),
            new self('SW_CART_URL', 'Shopware cart URL', FieldType::Text, SourceType::Context, 'context.cartUrl'),
        ];
    }
}
