<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Mapping\Field;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Mapping\Field\Source\Cents;
use Mvx\ActiveCampaign\Mapping\Field\Source\ValueType;
use Mvx\ActiveCampaign\Mapping\Field\Transform\TargetValueFormatter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TargetValueFormatter::class)]
#[CoversClass(Cents::class)]
final class TargetValueFormatterTest extends TestCase
{
    #[DataProvider('values')]
    public function testFormat(mixed $value, ValueType $valueType, ?FieldType $target, ?string $expected): void
    {
        static::assertSame($expected, TargetValueFormatter::format($value, $valueType, $target));
    }

    /**
     * @return iterable<string, array{mixed, ValueType, FieldType|null, string|null}>
     */
    public static function values(): iterable
    {
        $berlin = new \DateTimeImmutable('2026-03-04 00:30:00', new \DateTimeZone('Europe/Berlin'));
        yield 'null is omitted' => [null, ValueType::String, FieldType::Text, null];
        yield 'empty text clears' => ['', ValueType::String, FieldType::Text, ''];
        yield 'text' => ['Gold', ValueType::String, FieldType::Text, 'Gold'];
        yield 'text without type' => [12, ValueType::Number, null, '12'];
        yield 'list as text' => [['a', 'b'], ValueType::List, FieldType::Text, 'a, b'];
        yield 'bool as text' => [true, ValueType::Bool, FieldType::Text, 'Yes'];
        yield 'date as text' => [$berlin, ValueType::Date, FieldType::Text, '2026-03-03'];
        yield 'datetime as text' => [$berlin, ValueType::Datetime, FieldType::Hidden, '2026-03-03T23:30:00+00:00'];
        yield 'number int' => [7, ValueType::Number, FieldType::Number, '7'];
        yield 'number float' => [3.50, ValueType::Auto, FieldType::Number, '3.5'];
        yield 'number numeric text' => ['42', ValueType::Auto, FieldType::Number, '42'];
        yield 'number of text' => ['abc', ValueType::Auto, FieldType::Number, null];
        yield 'money integer math' => [new Cents(1234567), ValueType::Money, FieldType::Number, '12345.67'];
        yield 'money cents' => [new Cents(5), ValueType::Money, FieldType::Currency, '0.05'];
        yield 'negative money' => [new Cents(-250), ValueType::Money, FieldType::Number, '-2.50'];
        yield 'date in UTC' => [$berlin, ValueType::Datetime, FieldType::Date, '2026-03-03'];
        yield 'date of text' => ['2026-01-02T10:00:00+00:00', ValueType::Auto, FieldType::Date, '2026-01-02'];
        yield 'datetime ATOM UTC' => [$berlin, ValueType::Datetime, FieldType::Datetime, '2026-03-03T23:30:00+00:00'];
        yield 'invalid date omitted' => ['not a date', ValueType::Auto, FieldType::Date, null];
        yield 'dropdown' => ['gold', ValueType::Option, FieldType::Dropdown, 'gold'];
        yield 'dropdown of a list takes the first' => [['b', 'a'], ValueType::List, FieldType::Radio, 'b'];
        yield 'dropdown of bool' => [false, ValueType::Bool, FieldType::Radio, 'No'];
        yield 'multiselect' => [['red', 'blue'], ValueType::List, FieldType::Multiselect, '||red||blue||'];
        yield 'multiselect scalar' => ['red', ValueType::Auto, FieldType::Multiselect, '||red||'];
        yield 'multiselect empty clears' => [[], ValueType::List, FieldType::Multiselect, ''];
        yield 'checkbox checked' => [true, ValueType::Bool, FieldType::Checkbox, '||Yes||'];
        yield 'checkbox unchecked clears' => [false, ValueType::Bool, FieldType::Checkbox, ''];
    }

    public function testTextIsTruncatedByCharacters(): void
    {
        $value = TargetValueFormatter::format(str_repeat('ä', 300), ValueType::String, FieldType::Text);
        static::assertSame(255, mb_strlen((string) $value));
        static::assertSame(300, mb_strlen((string) TargetValueFormatter::format(str_repeat('ä', 300), ValueType::String, FieldType::Textarea)));
    }
}
