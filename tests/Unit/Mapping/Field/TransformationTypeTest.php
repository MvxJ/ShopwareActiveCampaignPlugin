<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Mapping\Field;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Mapping\Field\FieldMappingRecord;
use Mvx\ActiveCampaign\Mapping\Field\FieldValueResolver;
use Mvx\ActiveCampaign\Mapping\Field\MappingDirection;
use Mvx\ActiveCampaign\Mapping\Field\SourceType;
use Mvx\ActiveCampaign\Mapping\Field\TargetObject;
use Mvx\ActiveCampaign\Mapping\Field\Transform\TransformationType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TransformationType::class)]
#[CoversClass(FieldValueResolver::class)]
final class TransformationTypeTest extends TestCase
{
    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('transformations')]
    public function testTransformation(TransformationType $type, array $options, mixed $value, mixed $expected): void
    {
        static::assertNull($type->validate($options));
        static::assertSame($expected, $type->apply($value, $options));
    }

    /**
     * @return iterable<string, array{TransformationType, array<string, mixed>, mixed, mixed}>
     */
    public static function transformations(): iterable
    {
        $date = new \DateTimeImmutable('2026-03-04 23:30:00', new \DateTimeZone('Europe/Berlin'));
        yield 'dateFormat in UTC' => [TransformationType::DateFormat, ['format' => 'd.m.Y H:i'], $date, '04.03.2026 22:30'];
        yield 'dateFormat of a text' => [TransformationType::DateFormat, ['format' => 'Y'], '2025-01-02', '2025'];
        yield 'lowercase multibyte' => [TransformationType::Lowercase, [], 'ÄRGER', 'ärger'];
        yield 'uppercase list' => [TransformationType::Uppercase, [], ['a', 'b'], ['A', 'B']];
        yield 'trim' => [TransformationType::Trim, [], '  x ', 'x'];
        yield 'truncate' => [TransformationType::Truncate, ['length' => 3], 'Zürich', 'Zür'];
        yield 'valueMap hit' => [TransformationType::ValueMap, ['map' => ['mr' => 'Herr']], 'mr', 'Herr'];
        yield 'valueMap miss keeps value' => [TransformationType::ValueMap, ['map' => ['mr' => 'Herr']], 'mrs', 'mrs'];
        yield 'valueMap default' => [TransformationType::ValueMap, ['map' => ['mr' => 'Herr'], 'default' => '-'], 'x', '-'];
        yield 'valueMap bool key' => [TransformationType::ValueMap, ['map' => ['true' => 'VIP']], true, 'VIP'];
        yield 'boolean' => [TransformationType::Boolean, ['true' => 'Ja', 'false' => 'Nein'], false, 'Nein'];
        yield 'boolean null stays null' => [TransformationType::Boolean, ['true' => 'Ja', 'false' => 'Nein'], null, null];
        yield 'fallback for null' => [TransformationType::Fallback, ['value' => 'n/a'], null, 'n/a'];
        yield 'fallback empty clears' => [TransformationType::Fallback, ['value' => ''], null, ''];
        yield 'fallback keeps value' => [TransformationType::Fallback, ['value' => 'n/a'], 'x', 'x'];
        yield 'join' => [TransformationType::Join, ['separator' => ' | '], ['a', 'b'], 'a | b'];
    }

    public function testInvalidOptionsAreReported(): void
    {
        static::assertNotNull(TransformationType::DateFormat->validate([]));
        static::assertNotNull(TransformationType::Truncate->validate(['length' => 0]));
        static::assertNotNull(TransformationType::ValueMap->validate(['map' => ['a' => ['b']]]));
        static::assertNotNull(TransformationType::Boolean->validate(['true' => 'x']));
        static::assertNotNull(TransformationType::Fallback->validate([]));
        static::assertNotNull(TransformationType::Lowercase->validate(['x' => 1]));
    }

    public function testPipelineRunsInOrderBeforeTheTargetFormatter(): void
    {
        $mapping = self::mapping('customer.salutation', [
            ['type' => 'valueMap', 'options' => ['map' => ['mr' => 'herr']]],
            ['type' => 'uppercase'],
            ['type' => 'truncate', 'options' => ['length' => 3]],
        ], FieldType::Text);
        static::assertSame('HER', FieldValueResolver::resolve($mapping, ['customer.salutation' => 'mr']));

        $reversed = self::mapping('customer.salutation', [
            ['type' => 'uppercase'],
            ['type' => 'valueMap', 'options' => ['map' => ['mr' => 'herr']]],
        ], FieldType::Text);
        static::assertSame('MR', FieldValueResolver::resolve($reversed, ['customer.salutation' => 'mr']));
    }

    public function testConstantAndMissingSources(): void
    {
        $constant = new FieldMappingRecord('id', TargetObject::Contact, 'field:1', SourceType::Constant, 'shop-a', [], MappingDirection::Out, 0, FieldType::Text);
        static::assertSame('shop-a', FieldValueResolver::resolve($constant, []));
        static::assertNull(FieldValueResolver::resolve(self::mapping('customer.title', [], FieldType::Text), []), 'omitted');
        static::assertSame(['customer.title'], FieldValueResolver::paths([$constant, self::mapping('customer.title', [], null)]));
    }

    /**
     * @param list<array{type: string, options?: array<string, mixed>}> $transformations
     */
    private static function mapping(string $path, array $transformations, ?FieldType $type): FieldMappingRecord
    {
        return new FieldMappingRecord('id', TargetObject::Contact, 'field:1', SourceType::Field, $path, $transformations, MappingDirection::Out, 0, $type);
    }
}
