<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Mapping;

use Mvx\ActiveCampaign\Mapping\Field\MappingDirection;
use Mvx\ActiveCampaign\Mapping\Validation\MappingWriteValidator;
use Mvx\ActiveCampaign\Mapping\Validation\Transformations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MappingWriteValidator::class)]
#[CoversClass(Transformations::class)]
#[CoversClass(MappingDirection::class)]
final class MappingWriteValidatorTest extends TestCase
{
    public function testValidPayloadsPass(): void
    {
        static::assertCount(0, MappingWriteValidator::validatePayload('activecampaign_field_mapping', [
            'target_object' => 'contact',
            'source_type' => 'custom_field',
            'direction' => 'out',
            'transformations' => '[{"type":"dateFormat","options":{"format":"Y-m-d"}},{"type":"lowercase"}]',
        ]));
        static::assertCount(0, MappingWriteValidator::validatePayload('activecampaign_list_mapping', ['audience' => 'newsletter']));
        static::assertCount(0, MappingWriteValidator::validatePayload('activecampaign_tag_rule', ['action' => 'remove']));
    }

    public function testInboundMappingsNeedAWritableSourceAndReversibleTransformations(): void
    {
        $valid = [
            'target_object' => 'contact',
            'target_field' => 'field:7',
            'source_type' => 'custom_field',
            'source_path' => 'customer.customFields.loyalty',
            'direction' => 'both',
            'transformations' => '[{"type":"trim"},{"type":"valueMap","options":{"map":{"a":"A","b":"B"}}}]',
        ];
        static::assertCount(0, MappingWriteValidator::validatePayload('activecampaign_field_mapping', $valid));
        static::assertCount(0, MappingWriteValidator::validatePayload('activecampaign_field_mapping', ['direction' => 'in', 'source_type' => 'field', 'source_path' => 'customer.birthday'] + $valid));

        static::assertCount(1, MappingWriteValidator::validatePayload('activecampaign_field_mapping', ['source_type' => 'aggregate', 'source_path' => 'aggregate.orderCount'] + $valid), 'not writable');
        static::assertCount(1, MappingWriteValidator::validatePayload('activecampaign_field_mapping', ['source_path' => 'billingAddress.customFields.x'] + $valid), 'address custom field');
        static::assertCount(1, MappingWriteValidator::validatePayload('activecampaign_field_mapping', ['transformations' => '[{"type":"lowercase"}]'] + $valid), 'not reversible');
        static::assertCount(1, MappingWriteValidator::validatePayload('activecampaign_field_mapping', ['transformations' => '[{"type":"valueMap","options":{"map":{"a":"X","b":"X"}}}]'] + $valid), 'not bijective');
        static::assertCount(1, MappingWriteValidator::validatePayload('activecampaign_field_mapping', ['target_field' => 'email', 'source_type' => 'field', 'source_path' => 'customer.firstName'] + $valid), 'e-mail');
        static::assertCount(0, MappingWriteValidator::validatePayload('activecampaign_field_mapping', ['direction' => 'out', 'source_type' => 'aggregate', 'source_path' => 'aggregate.orderCount', 'transformations' => '[{"type":"lowercase"}]'] + $valid), 'out is free');
    }

    public function testUnknownEnumValuesAreRejected(): void
    {
        static::assertCount(3, MappingWriteValidator::validatePayload('activecampaign_field_mapping', [
            'target_object' => 'invoice',
            'source_type' => 'magic',
            'direction' => 'sideways',
        ]));
        static::assertCount(1, MappingWriteValidator::validatePayload('activecampaign_list_mapping', ['audience' => 'everyone']));
        static::assertCount(1, MappingWriteValidator::validatePayload('activecampaign_tag_rule', ['action' => 'toggle']));
    }

    /**
     * @param array<array-key, mixed> $value
     */
    #[DataProvider('invalidTransformations')]
    public function testInvalidTransformationsAreRejected(array $value): void
    {
        static::assertFalse(Transformations::isValid($value));
        static::assertSame([], Transformations::decode(json_encode($value)));
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>}>
     */
    public static function invalidTransformations(): iterable
    {
        yield 'object instead of list' => [['type' => 'upper']];
        yield 'missing type' => [[['options' => ['a' => 1]]]];
        yield 'empty type' => [[['type' => '']]];
        yield 'unknown key' => [[['type' => 'upper', 'when' => 'always']]];
        yield 'options as list' => [[['type' => 'upper', 'options' => [1, 2]]]];
        yield 'scalar entry' => [['upper']];
    }

    public function testFieldMappingsNeedKnownTransformationsSourcesAndTargets(): void
    {
        static::assertCount(0, MappingWriteValidator::validatePayload('activecampaign_field_mapping', [
            'target_object' => 'contact',
            'target_field' => 'field:12',
            'target_field_type' => 'multiselect',
            'source_type' => 'field',
            'source_path' => 'customer.tags',
            'transformations' => '[{"type":"truncate","options":{"length":10}}]',
        ]));
        static::assertCount(5, MappingWriteValidator::validatePayload('activecampaign_field_mapping', [
            'target_object' => 'contact',
            'target_field' => 'field:abc',
            'target_field_type' => 'blob',
            'source_type' => 'aggregate',
            'source_path' => 'customer.tags',
            'transformations' => '[{"type":"upper"},{"type":"truncate"}]',
        ]));
    }

    public function testDirectionIncludes(): void
    {
        static::assertTrue(MappingDirection::Both->includes(MappingDirection::Out));
        static::assertTrue(MappingDirection::Both->includes(MappingDirection::In));
        static::assertFalse(MappingDirection::Out->includes(MappingDirection::In));
        static::assertFalse(MappingDirection::In->includes(MappingDirection::Out));
        static::assertTrue(MappingDirection::In->includesIn());
        static::assertFalse(MappingDirection::Out->includes(MappingDirection::Both));
    }

    public function testAccountAndDealTargetsAreOutboundCustomFields(): void
    {
        $deal = ['target_object' => 'deal', 'target_field' => 'field:3', 'source_type' => 'field', 'source_path' => 'order.orderNumber', 'direction' => 'out'];
        static::assertCount(0, MappingWriteValidator::validatePayload('activecampaign_field_mapping', $deal));
        static::assertCount(0, MappingWriteValidator::validatePayload('activecampaign_field_mapping', ['target_object' => 'account', 'source_path' => 'customer.company'] + $deal));
        static::assertCount(1, MappingWriteValidator::validatePayload('activecampaign_field_mapping', ['target_field' => 'title'] + $deal));
        static::assertNotCount(0, MappingWriteValidator::validatePayload('activecampaign_field_mapping', ['direction' => 'both'] + $deal));
        static::assertCount(1, MappingWriteValidator::validatePayload('activecampaign_field_mapping', ['target_object' => 'account'] + $deal), 'order sources: deals only');
        static::assertCount(1, MappingWriteValidator::validatePayload('activecampaign_field_mapping', ['target_object' => 'contact'] + $deal), 'order sources: deals only');
    }
}
