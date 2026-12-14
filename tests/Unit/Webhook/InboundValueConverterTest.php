<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Webhook;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Mapping\Field\Transform\InboundValueConverter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InboundValueConverter::class)]
final class InboundValueConverterTest extends TestCase
{
    public function testEveryReversibleTransformationIsReversed(): void
    {
        static::assertSame('Gold', InboundValueConverter::convert('  Gold ', [['type' => 'trim']], FieldType::Text));
        static::assertTrue(InboundValueConverter::convert('Ja', [['type' => 'boolean', 'options' => ['true' => 'Ja', 'false' => 'Nein']]], FieldType::Text));
        static::assertFalse(InboundValueConverter::convert('Nein', [['type' => 'boolean', 'options' => ['true' => 'Ja', 'false' => 'Nein']]], FieldType::Text));
        static::assertSame('gold', InboundValueConverter::convert('Gold', [['type' => 'valueMap', 'options' => ['map' => ['gold' => 'Gold', 'silver' => 'Silver']]]], FieldType::Dropdown));
        static::assertSame('bronze', InboundValueConverter::convert('bronze', [['type' => 'valueMap', 'options' => ['map' => ['gold' => 'Gold']]]], FieldType::Dropdown), 'unmapped values stay');

        $date = InboundValueConverter::convert('01.04.1990', [['type' => 'dateFormat', 'options' => ['format' => 'd.m.Y']]], FieldType::Text);
        static::assertInstanceOf(\DateTimeImmutable::class, $date);
        static::assertSame('1990-04-01', $date->format('Y-m-d'));

        static::assertSame('gold', InboundValueConverter::convert(' Gold ', [['type' => 'valueMap', 'options' => ['map' => ['gold' => 'Gold']]], ['type' => 'trim']], FieldType::Text), 'reverse order');
    }

    public function testOptionValuesAreUnwrapped(): void
    {
        static::assertTrue(InboundValueConverter::convert('||Yes||', [], FieldType::Checkbox));
        static::assertFalse(InboundValueConverter::convert('', [], FieldType::Checkbox));
        static::assertSame(['a', 'b'], InboundValueConverter::convert('||a||b||', [], FieldType::Multiselect));
    }

    public function testValuesThatCannotBeConvertedAreRejected(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        InboundValueConverter::convert('maybe', [['type' => 'boolean', 'options' => ['true' => 'Ja', 'false' => 'Nein']]], FieldType::Text);
    }

    public function testOnlyReversibleTransformationsAreAllowed(): void
    {
        static::assertNull(InboundValueConverter::reversibilityError([['type' => 'trim'], ['type' => 'valueMap', 'options' => ['map' => ['a' => 'A', 'b' => 'B']]]]));
        static::assertNotNull(InboundValueConverter::reversibilityError([['type' => 'lowercase']]));
        static::assertNotNull(InboundValueConverter::reversibilityError([['type' => 'truncate', 'options' => ['length' => 3]]]));
        static::assertNotNull(InboundValueConverter::reversibilityError([['type' => 'valueMap', 'options' => ['map' => ['a' => 'X', 'b' => 'X']]]]), 'not bijective');
        static::assertNotNull(InboundValueConverter::reversibilityError([['type' => 'valueMap', 'options' => ['map' => ['a' => 'A'], 'default' => 'Z']]]), 'default');
    }
}
