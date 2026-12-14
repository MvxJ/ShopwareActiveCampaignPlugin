<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Transform;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Mapping\Field\Source\Cents;
use Mvx\ActiveCampaign\Mapping\Field\Source\CustomFieldCatalog;
use Mvx\ActiveCampaign\Mapping\Field\Source\ValueType;

/**
 * Writes a (transformed) source value in the format of the ActiveCampaign field type. Always the
 * last step of a mapping. null means "omit the field" (an empty Shopware value never clears data in
 * ActiveCampaign); an empty text clears it.
 *
 * @todo sandbox: formats of contact/sync and bulk_import field values (multiselect `||a||b||`,
 *       datetime ATOM, number and currency as decimal text) are taken from the API documentation.
 */
final class TargetValueFormatter
{
    public const TEXT_LIMIT = 255;
    public const TEXTAREA_LIMIT = 65535;

    private function __construct()
    {
    }

    public static function format(mixed $value, ValueType $valueType, ?FieldType $target): ?string
    {
        if ($value === null) {
            return null;
        }

        return match ($target) {
            FieldType::Number, FieldType::Currency => self::number($value),
            FieldType::Date => self::date($value)?->format('Y-m-d'),
            FieldType::Datetime => self::date($value)?->format(\DateTimeInterface::ATOM),
            FieldType::Multiselect, FieldType::Checkbox => self::options($value),
            FieldType::Dropdown, FieldType::Radio => self::option($value, $valueType),
            FieldType::Textarea => self::limit(self::text($value, $valueType), self::TEXTAREA_LIMIT),
            default => self::limit(self::text($value, $valueType), self::TEXT_LIMIT),
        };
    }

    private static function number(mixed $value): ?string
    {
        return match (true) {
            $value instanceof Cents => $value->toDecimal(),
            \is_int($value) => (string) $value,
            \is_bool($value) => $value ? '1' : '0',
            \is_float($value) => self::decimal($value),
            \is_string($value) && is_numeric(trim($value)) => str_contains($value, '.') || str_contains(strtolower($value), 'e')
                ? self::decimal((float) $value) : (string) (int) $value,
            default => null,
        };
    }

    private static function decimal(float $value): string
    {
        $text = rtrim(rtrim(\sprintf('%.6F', $value), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        if (\is_string($value) && trim($value) !== '') {
            try {
                $value = new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
            } catch (\Exception) {
                return null;
            }
        }

        return $value instanceof \DateTimeInterface
            ? \DateTimeImmutable::createFromInterface($value)->setTimezone(new \DateTimeZone('UTC'))
            : null;
    }

    private static function options(mixed $value): string
    {
        if (\is_bool($value)) {
            // a Shopware bool fills the single option of a checkbox; unchecked clears it
            return $value ? '||' . CustomFieldCatalog::CHECKED . '||' : '';
        }
        $values = array_values(array_filter(
            array_map(static fn (mixed $item): string => self::scalar($item), \is_array($value) ? $value : [$value]),
            static fn (string $item): bool => $item !== '',
        ));

        return $values === [] ? '' : '||' . implode('||', $values) . '||';
    }

    private static function option(mixed $value, ValueType $valueType): ?string
    {
        if (\is_array($value)) {
            $value = $value === [] ? null : reset($value);
        }
        if ($value === null) {
            return null;
        }

        return self::text($value, $valueType);
    }

    private static function text(mixed $value, ValueType $valueType): string
    {
        return match (true) {
            \is_array($value) => implode(', ', array_filter(array_map(self::scalar(...), $value), static fn (string $item): bool => $item !== '')),
            \is_bool($value) => $value ? 'Yes' : 'No',
            $value instanceof \DateTimeInterface => \DateTimeImmutable::createFromInterface($value)->setTimezone(new \DateTimeZone('UTC'))
                ->format($valueType === ValueType::Date ? 'Y-m-d' : \DateTimeInterface::ATOM),
            default => self::scalar($value),
        };
    }

    private static function scalar(mixed $value): string
    {
        return match (true) {
            $value instanceof Cents => $value->toDecimal(),
            \is_float($value) => self::decimal($value),
            \is_bool($value) => $value ? 'Yes' : 'No',
            \is_scalar($value) => (string) $value,
            $value instanceof \DateTimeInterface => \DateTimeImmutable::createFromInterface($value)->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
            default => '',
        };
    }

    private static function limit(string $value, int $length): string
    {
        return mb_strlen($value) > $length ? mb_substr($value, 0, $length) : $value;
    }
}
