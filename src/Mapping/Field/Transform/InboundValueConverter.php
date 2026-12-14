<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Transform;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Mapping\Field\Source\CustomFieldCatalog;

/**
 * Turns a value delivered by ActiveCampaign back into a Shopware value for mappings with the
 * direction in or both: the transformations are reversed in the opposite order. Only reversible
 * transformations are allowed for these directions (see reversibilityError()):
 *
 *  - trim: trimmed again;
 *  - boolean {true, false}: the texts become true / false, other values cannot be converted;
 *  - valueMap {map}: the inverted map (it must be bijective), unmapped values keep their value;
 *  - dateFormat {format}: parsed with the format (UTC).
 *
 * Multi-option values ("||a||b||") are unwrapped; a checkbox with the single option of a Shopware
 * bool becomes true, an empty one false.
 */
final class InboundValueConverter
{
    private const REVERSIBLE = [TransformationType::Trim, TransformationType::Boolean, TransformationType::ValueMap, TransformationType::DateFormat];

    /**
     * @param list<array{type: string, options?: array<string, mixed>}> $transformations
     *
     * @throws \UnexpectedValueException when the value cannot be converted
     */
    public static function convert(string $value, array $transformations, ?FieldType $targetType): mixed
    {
        $converted = self::unwrap($value);
        $hasBoolean = false;
        foreach (array_reverse($transformations) as $transformation) {
            $type = TransformationType::tryFrom($transformation['type']);
            $options = $transformation['options'] ?? [];
            $text = match (true) {
                \is_array($converted) => implode(',', $converted),
                \is_string($converted) => $converted,
                default => throw new \UnexpectedValueException('Only one transformation can produce a bool or a date.'),
            };
            $converted = match ($type) {
                TransformationType::Trim => trim($text),
                TransformationType::Boolean => self::boolean($text, $options),
                TransformationType::ValueMap => self::unmap($text, $options),
                TransformationType::DateFormat => self::date($text, \is_string($options['format'] ?? null) ? $options['format'] : 'Y-m-d'),
                default => throw new \UnexpectedValueException(\sprintf('The transformation %s cannot be reversed.', $transformation['type'])),
            };
            $hasBoolean = $hasBoolean || $type === TransformationType::Boolean;
        }

        if (!$hasBoolean && $targetType === FieldType::Checkbox) {
            if ($converted === CustomFieldCatalog::CHECKED) {
                return true;
            }
            if ($converted === '' || $converted === []) {
                return false;
            }
        }

        return $converted;
    }

    /**
     * Why the transformations of a mapping cannot be reversed, or null when they can.
     *
     * @param list<array{type: string, options?: array<string, mixed>}> $transformations
     */
    public static function reversibilityError(array $transformations): ?string
    {
        foreach ($transformations as $transformation) {
            $type = TransformationType::tryFrom($transformation['type']);
            if ($type === null || !\in_array($type, self::REVERSIBLE, true)) {
                return \sprintf('The transformation %s cannot be reversed for the direction in.', $transformation['type']);
            }
            if ($type === TransformationType::ValueMap) {
                $map = \is_array($transformation['options']['map'] ?? null) ? $transformation['options']['map'] : [];
                $targets = array_map(static fn (mixed $target): string => \is_scalar($target) ? (string) $target : '', $map);
                if (\count(array_unique($targets)) !== \count($targets) || isset($transformation['options']['default'])) {
                    return 'A value map for the direction in must map every value to a different value and have no default.';
                }
            }
        }

        return null;
    }

    /**
     * @return string|list<string>
     */
    private static function unwrap(string $value): string|array
    {
        if (\strlen($value) >= 4 && str_starts_with($value, '||') && str_ends_with($value, '||')) {
            $items = array_values(array_filter(explode('||', substr($value, 2, -2)), static fn (string $item): bool => $item !== ''));

            return \count($items) === 1 ? $items[0] : $items;
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function boolean(string $value, array $options): bool
    {
        return match ($value) {
            \is_string($options['true'] ?? null) ? $options['true'] : 'Yes' => true,
            \is_string($options['false'] ?? null) ? $options['false'] : 'No' => false,
            default => throw new \UnexpectedValueException('The value is neither the yes nor the no text.'),
        };
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function unmap(string $value, array $options): string
    {
        $map = \is_array($options['map'] ?? null) ? $options['map'] : [];
        foreach ($map as $from => $to) {
            if (\is_scalar($to) && (string) $to === $value) {
                return (string) $from;
            }
        }

        return $value;
    }

    private static function date(string $value, string $format): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!' . $format, trim($value), new \DateTimeZone('UTC'));
        if ($date === false) {
            throw new \UnexpectedValueException(\sprintf('The value does not match the date format %s.', $format));
        }

        return $date;
    }
}
