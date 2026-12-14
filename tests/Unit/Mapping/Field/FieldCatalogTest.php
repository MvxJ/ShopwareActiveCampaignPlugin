<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Mapping\Field;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Mapping\Field\Remote\FieldOptionSynchronizer;
use Mvx\ActiveCampaign\Mapping\Field\Remote\FieldRequest;
use Mvx\ActiveCampaign\Mapping\Field\Remote\Perstag;
use Mvx\ActiveCampaign\Mapping\Field\Source\CustomFieldCatalog;
use Mvx\ActiveCampaign\Mapping\Field\Source\SourceCatalog;
use Mvx\ActiveCampaign\Mapping\Field\Source\ValueType;
use Mvx\ActiveCampaign\Mapping\Field\SourceType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CustomFieldCatalog::class)]
#[CoversClass(SourceCatalog::class)]
#[CoversClass(Perstag::class)]
#[CoversClass(FieldRequest::class)]
#[CoversClass(FieldOptionSynchronizer::class)]
final class FieldCatalogTest extends TestCase
{
    public function testShopwareCustomFieldTypesSuggestActiveCampaignTypes(): void
    {
        $single = CustomFieldCatalog::describe('select', [
            'componentName' => 'sw-single-select',
            'options' => [['value' => 'gold', 'label' => ['de-DE' => 'Gold DE', 'en-GB' => 'Gold']], ['value' => 'silver', 'label' => ['de-DE' => 'Silber']]],
        ]);
        static::assertSame([ValueType::Option, FieldType::Dropdown, ['gold' => 'Gold', 'silver' => 'Silber']], $single);
        static::assertSame([ValueType::List, FieldType::Multiselect], \array_slice(CustomFieldCatalog::describe('select', ['componentName' => 'sw-multi-select']), 0, 2));
        static::assertSame([ValueType::Bool, FieldType::Checkbox, ['Yes' => 'Yes']], CustomFieldCatalog::describe('bool', []));
        static::assertSame([ValueType::Date, FieldType::Date, []], CustomFieldCatalog::describe('datetime', ['dateType' => 'date']));
        static::assertSame([ValueType::Datetime, FieldType::Datetime, []], CustomFieldCatalog::describe('datetime', ['dateType' => 'datetime']));
        static::assertSame([ValueType::Number, FieldType::Number, []], CustomFieldCatalog::describe('float', []));
        static::assertSame([ValueType::String, FieldType::Text, []], CustomFieldCatalog::describe('entity', []));
    }

    public function testSourcePaths(): void
    {
        static::assertTrue(SourceCatalog::isValidPath(SourceType::Field, 'billingAddress.country'));
        static::assertTrue(SourceCatalog::isValidPath(SourceType::Aggregate, 'aggregate.lifetimeValue'));
        static::assertFalse(SourceCatalog::isValidPath(SourceType::Field, 'aggregate.lifetimeValue'), 'wrong source type');
        static::assertTrue(SourceCatalog::isValidPath(SourceType::CustomField, 'shippingAddress.customFields.floor_no'));
        static::assertFalse(SourceCatalog::isValidPath(SourceType::CustomField, 'order.customFields.x'));
        static::assertSame(ValueType::Money, SourceCatalog::valueType('aggregate.averageOrderValue'));
        static::assertSame(ValueType::Auto, SourceCatalog::valueType('customer.customFields.x'));
    }

    public function testPersonalizationTags(): void
    {
        static::assertSame('LOYALTY_LEVEL', Perstag::normalize(' loyalty-level! '));
        static::assertSame('GROSSE_ZAHL', Perstag::normalize('Größe Zahl'));
        static::assertTrue(Perstag::equals('sw_order_count', 'SW_ORDER_COUNT'));
        static::assertFalse(Perstag::equals('', ''));
        static::assertSame('SHOPWARE_BIRTHDAY', (new FieldRequest('Shopware birthday', FieldType::Date))->perstag);
    }

    public function testFieldRequestKeepsOptionsOnlyForOptionTypes(): void
    {
        $request = FieldRequest::fromArray(['title' => 'Tier', 'type' => 'dropdown', 'options' => [['value' => 'gold'], ['value' => '']], 'listIds' => ['3', 0]]);
        static::assertSame(['gold' => 'gold'], $request->options);
        static::assertSame([3], $request->listIds);
        static::assertSame([], FieldRequest::fromArray(['title' => 'Tier', 'type' => 'text', 'options' => [['value' => 'gold']]])->options);

        $this->expectException(\InvalidArgumentException::class);
        FieldRequest::fromArray(['title' => 'Tier', 'type' => 'magic']);
    }

    public function testOptionSyncOnlyAddsMissingValues(): void
    {
        static::assertSame(
            ['bronze' => 'Bronze'],
            FieldOptionSynchronizer::missing(['gold' => 'Gold', 'bronze' => 'Bronze'], ['gold' => 'Golden', 'platinum' => 'Platinum']),
        );
        static::assertSame([], FieldOptionSynchronizer::missing(['one' => 'One'], ['one' => 'Eins']));
    }
}
