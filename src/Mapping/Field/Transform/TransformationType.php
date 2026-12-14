<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Transform;

/**
 * Transformations of field mappings, executed in the stored order before the target formatter.
 * Lists (tags, multi selects) are transformed per element by the string transformations.
 *
 *  - dateFormat {format}: PHP date format, in UTC (for text fields)
 *  - lowercase, uppercase, trim
 *  - truncate {length}
 *  - valueMap {map: {from: to}, default?}: unmapped values keep their value unless a default is set
 *  - boolean {true, false}: texts for yes and no
 *  - fallback {value}: replaces an empty value; `""` clears the field in ActiveCampaign
 *  - join {separator}: joins a list into one text
 */
enum TransformationType: string
{
    case DateFormat = 'dateFormat';
    case Lowercase = 'lowercase';
    case Uppercase = 'uppercase';
    case Trim = 'trim';
    case Truncate = 'truncate';
    case ValueMap = 'valueMap';
    case Boolean = 'boolean';
    case Fallback = 'fallback';
    case Join = 'join';

    /**
     * @param array<string, mixed> $options
     *
     * @return string|null error message
     */
    public function validate(array $options): ?string
    {
        return match ($this) {
            self::DateFormat => \is_string($options['format'] ?? null) && $options['format'] !== '' ? null : 'dateFormat needs a "format".',
            self::Truncate => \is_int($options['length'] ?? null) && $options['length'] > 0 ? null : 'truncate needs a positive "length".',
            self::ValueMap => \is_array($options['map'] ?? null) && self::scalars($options['map']) && (!isset($options['default']) || \is_scalar($options['default']))
                ? null : 'valueMap needs a "map" of texts.',
            self::Boolean => \is_string($options['true'] ?? null) && \is_string($options['false'] ?? null) ? null : 'boolean needs "true" and "false" texts.',
            self::Fallback => \is_scalar($options['value'] ?? null) ? null : 'fallback needs a "value".',
            self::Join => !isset($options['separator']) || \is_string($options['separator']) ? null : 'The separator of join must be a text.',
            default => $options === [] ? null : $this->value . ' has no options.',
        };
    }

    /**
     * @param array<string, mixed> $options
     */
    public function apply(mixed $value, array $options): mixed
    {
        if (\is_array($value) && !\in_array($this, [self::Fallback, self::Join, self::Boolean], true)) {
            return array_values(array_filter(
                array_map(fn (mixed $item): mixed => $this->apply($item, $options), $value),
                static fn (mixed $item): bool => $item !== null && $item !== '',
            ));
        }

        return match ($this) {
            self::DateFormat => self::formatDate($value, \is_string($options['format'] ?? null) ? $options['format'] : 'Y-m-d'),
            self::Lowercase => \is_string($value) ? mb_strtolower($value) : $value,
            self::Uppercase => \is_string($value) ? mb_strtoupper($value) : $value,
            self::Trim => \is_string($value) ? trim($value) : $value,
            self::Truncate => \is_string($value) ? mb_substr($value, 0, \is_int($options['length'] ?? null) ? max(1, $options['length']) : 255) : $value,
            self::ValueMap => self::map($value, $options),
            self::Boolean => $value === null ? null : (self::truthy($value) ? self::text($options['true'] ?? 'Yes') : self::text($options['false'] ?? 'No')),
            self::Fallback => $value === null || $value === '' || $value === [] ? self::text($options['value'] ?? '') : $value,
            self::Join => \is_array($value) ? implode(\is_string($options['separator'] ?? null) ? $options['separator'] : ', ', array_map(self::text(...), $value)) : $value,
        };
    }

    private static function formatDate(mixed $value, string $format): mixed
    {
        if (\is_string($value)) {
            try {
                $value = new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
            } catch (\Exception) {
                return $value;
            }
        }

        return $value instanceof \DateTimeInterface
            ? \DateTimeImmutable::createFromInterface($value)->setTimezone(new \DateTimeZone('UTC'))->format($format)
            : $value;
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function map(mixed $value, array $options): mixed
    {
        if ($value === null) {
            return null;
        }
        $map = \is_array($options['map'] ?? null) ? $options['map'] : [];
        $key = \is_bool($value) ? ($value ? 'true' : 'false') : self::text($value);
        if (\array_key_exists($key, $map) && \is_scalar($map[$key])) {
            return (string) $map[$key];
        }

        return isset($options['default']) && \is_scalar($options['default']) ? (string) $options['default'] : $value;
    }

    private static function truthy(mixed $value): bool
    {
        return match (true) {
            \is_bool($value) => $value,
            \is_string($value) => !\in_array(mb_strtolower(trim($value)), ['', '0', 'false', 'no', 'off'], true),
            \is_array($value) => $value !== [],
            default => (bool) $value,
        };
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            \is_bool($value) => $value ? '1' : '0',
            \is_scalar($value) => (string) $value,
            $value instanceof \DateTimeInterface => \DateTimeImmutable::createFromInterface($value)->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
            $value instanceof \Stringable => (string) $value,
            default => '',
        };
    }

    /**
     * @param array<mixed> $map
     */
    private static function scalars(array $map): bool
    {
        foreach ($map as $value) {
            if (!\is_scalar($value)) {
                return false;
            }
        }

        return true;
    }
}
