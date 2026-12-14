<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Source;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType as T;
use Mvx\ActiveCampaign\Mapping\Field\SourceType as S;

/**
 * Shopware values that field mappings can read: static paths (customer, default addresses,
 * aggregates, context) and the custom fields of customers and addresses (CustomFieldCatalog).
 * Paths marked for recipients are also filled for newsletter recipients without a customer
 * account; other paths are empty for them.
 */
final readonly class SourceCatalog
{
    public const ADDRESS_FIELDS = [
        'street' => true, 'zipcode' => true, 'city' => true, 'country' => false, 'countryName' => false, 'state' => false,
        'company' => false, 'department' => false, 'phoneNumber' => false, 'additionalAddressLine1' => false, 'additionalAddressLine2' => false,
    ];

    public function __construct(
        private CustomFieldCatalog $customFields,
    ) {
    }

    /**
     * @return list<CatalogEntry>
     */
    public function entries(): array
    {
        return [...array_values(self::staticEntries()), ...$this->customFields->entries()];
    }

    /**
     * @return array<string, CatalogEntry> keyed by path
     */
    public static function staticEntries(): array
    {
        $entries = [
            // [path, source type, value type, suggested AC type, newsletter recipients]
            ['customer.customerNumber', S::Field, ValueType::String, T::Text, false],
            ['customer.email', S::Field, ValueType::String, T::Text, true],
            ['customer.firstName', S::Field, ValueType::String, T::Text, true],
            ['customer.lastName', S::Field, ValueType::String, T::Text, true],
            ['customer.salutation', S::Field, ValueType::Option, T::Dropdown, true],
            ['customer.title', S::Field, ValueType::String, T::Text, true],
            ['customer.company', S::Field, ValueType::String, T::Text, false],
            ['customer.birthday', S::Field, ValueType::Date, T::Date, false],
            ['customer.accountType', S::Field, ValueType::Option, T::Dropdown, false],
            ['customer.vatIds', S::Field, ValueType::List, T::Text, false],
            ['customer.createdAt', S::Field, ValueType::Datetime, T::Datetime, false],
            ['customer.firstLogin', S::Field, ValueType::Datetime, T::Datetime, false],
            ['customer.active', S::Field, ValueType::Bool, T::Checkbox, false],
            ['customer.guest', S::Field, ValueType::Bool, T::Checkbox, false],
            ['customer.tags', S::Field, ValueType::List, T::Multiselect, false],
            ['customer.group', S::Field, ValueType::Option, T::Dropdown, false],
            ['customer.groupId', S::Field, ValueType::String, T::Text, false],
        ];
        foreach (['billingAddress', 'shippingAddress'] as $address) {
            foreach (self::ADDRESS_FIELDS as $field => $recipients) {
                $type = \in_array($field, ['country', 'state'], true) ? ValueType::Option : ValueType::String;
                $entries[] = [$address . '.' . $field, S::Field, $type, $type === ValueType::Option ? T::Dropdown : T::Text, $recipients && $address === 'billingAddress'];
            }
        }
        array_push(
            $entries,
            ['aggregate.orderCount', S::Aggregate, ValueType::Number, T::Number, false],
            ['aggregate.lifetimeValue', S::Aggregate, ValueType::Money, T::Number, false],
            ['aggregate.averageOrderValue', S::Aggregate, ValueType::Money, T::Number, false],
            ['aggregate.lastOrderDate', S::Aggregate, ValueType::Datetime, T::Date, false],
            ['aggregate.favouriteCategoryName', S::Aggregate, ValueType::String, T::Text, false],
            ['context.salesChannelId', S::Context, ValueType::String, T::Text, true],
            ['context.salesChannelName', S::Context, ValueType::Option, T::Dropdown, true],
            ['context.languageLocale', S::Context, ValueType::Option, T::Dropdown, true],
            ['context.languageName', S::Context, ValueType::Option, T::Dropdown, true],
            ['context.currencyIso', S::Context, ValueType::Option, T::Dropdown, true],
            ['context.storefrontUrl', S::Context, ValueType::String, T::Text, true],
            ['context.cartUrl', S::Context, ValueType::String, T::Text, true],
            ['context.accountUrl', S::Context, ValueType::String, T::Text, true],
            // read by deal field mappings only (Crm\Field\CrmFieldValues)
            ['order.orderNumber', S::Field, ValueType::String, T::Text, false],
            ['order.orderDate', S::Field, ValueType::Datetime, T::Date, false],
            ['order.amountTotal', S::Field, ValueType::Money, T::Currency, false],
            ['order.amountNet', S::Field, ValueType::Money, T::Currency, false],
            ['order.currency', S::Field, ValueType::Option, T::Dropdown, false],
            ['order.customerComment', S::Field, ValueType::String, T::Textarea, false],
            ['order.affiliateCode', S::Field, ValueType::String, T::Text, false],
            ['order.campaignCode', S::Field, ValueType::String, T::Text, false],
        );

        $catalog = [];
        foreach ($entries as [$path, $sourceType, $valueType, $suggested, $recipients]) {
            $catalog[$path] = new CatalogEntry($path, $sourceType, $valueType, $suggested, strstr($path, '.', true) ?: $path, null, [], $recipients);
        }

        return $catalog;
    }

    /** Customer fields that webhooks may write (mappings with the direction in or both). */
    public const INBOUND_FIELDS = ['customer.firstName', 'customer.lastName', 'customer.title', 'customer.birthday'];

    /**
     * Whether a mapping with the direction in or both may write the source: the listed customer
     * fields and custom fields of the customer.
     */
    public static function isInboundWritable(S $sourceType, ?string $path): bool
    {
        return match ($sourceType) {
            S::Field => \in_array($path, self::INBOUND_FIELDS, true),
            S::CustomField => $path !== null && (CustomFieldCatalog::parsePath($path)['prefix'] ?? null) === 'customer',
            default => false,
        };
    }

    public static function valueType(string $path): ValueType
    {
        return isset(self::staticEntries()[$path]) ? self::staticEntries()[$path]->valueType : ValueType::Auto;
    }

    /**
     * Whether a mapping of the source type may read the path. Custom fields are not checked against
     * the database: a removed custom field just yields no value.
     */
    public static function isValidPath(S $sourceType, string $path): bool
    {
        return match ($sourceType) {
            S::Constant => true,
            S::CustomField => CustomFieldCatalog::parsePath($path) !== null,
            default => (self::staticEntries()[$path] ?? null)?->sourceType === $sourceType,
        };
    }
}
