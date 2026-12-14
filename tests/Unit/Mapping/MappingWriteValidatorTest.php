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
            'direction' => 'both',
            'transformations' => '[{"type":"dateFormat","options":{"format":"Y-m-d"}},{"type":"lowercase"}]',
        ]));
        static::assertCount(0, MappingWriteValidator::validatePayload('activecampaign_list_mapping', ['audience' => 'newsletter']));
        static::assertCount(0, MappingWriteValidator::validatePayload('activecampaign_tag_rule', ['action' => 'remove']));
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
}
