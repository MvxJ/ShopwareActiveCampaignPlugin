<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Source;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Mapping\Field\SourceType;

/**
 * Shopware custom fields of customers and customer addresses as mapping sources, with the
 * ActiveCampaign type that fits them: select → dropdown (multi select → multiselect, options from
 * the configuration), bool → checkbox with one option, date → date, datetime → datetime, number →
 * number, everything else → text.
 */
final readonly class CustomFieldCatalog
{
    /** entity => path prefixes */
    private const ENTITIES = [
        'customer' => ['customer'],
        'customer_address' => ['billingAddress', 'shippingAddress'],
    ];

    public const CHECKED = 'Yes';

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @return array{prefix: string, name: string}|null for `<customer|billingAddress|shippingAddress>.customFields.<name>`
     */
    public static function parsePath(string $path): ?array
    {
        if (preg_match('/^(customer|billingAddress|shippingAddress)\.customFields\.([A-Za-z0-9_\-]+)$/', $path, $match) !== 1) {
            return null;
        }

        return ['prefix' => $match[1], 'name' => $match[2]];
    }

    /**
     * @return list<CatalogEntry>
     */
    public function entries(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT DISTINCT cf.`name`, cf.`type`, cf.`config`, r.`entity_name`
             FROM `custom_field` cf
             INNER JOIN `custom_field_set_relation` r ON r.`set_id` = cf.`set_id`
             WHERE cf.`active` = 1 AND r.`entity_name` IN (\'customer\', \'customer_address\')
             ORDER BY r.`entity_name`, cf.`name`',
        );

        $entries = [];
        foreach ($rows as $row) {
            if (!\is_string($row['name']) || !\is_string($row['entity_name'])) {
                continue;
            }
            $config = \is_string($row['config']) ? json_decode($row['config'], true) : null;
            $config = \is_array($config) ? $config : [];
            [$valueType, $fieldType, $options] = self::describe(\is_string($row['type']) ? $row['type'] : 'text', $config);
            foreach (self::ENTITIES[$row['entity_name']] ?? [] as $prefix) {
                $entries[] = new CatalogEntry(
                    $prefix . '.customFields.' . $row['name'],
                    SourceType::CustomField,
                    $valueType,
                    $fieldType,
                    $prefix,
                    self::label($config['label'] ?? null) ?? $row['name'],
                    $options,
                );
            }
        }

        return $entries;
    }

    /**
     * Value type, suggested ActiveCampaign type and options of a Shopware custom field.
     *
     * @param array<mixed> $config
     *
     * @return array{ValueType, FieldType, array<string, string>}
     */
    public static function describe(string $type, array $config): array
    {
        $component = \is_string($config['componentName'] ?? null) ? $config['componentName'] : '';

        return match (true) {
            $type === 'select' => [
                str_contains($component, 'multi') ? ValueType::List : ValueType::Option,
                str_contains($component, 'multi') ? FieldType::Multiselect : FieldType::Dropdown,
                self::options($config['options'] ?? null),
            ],
            \in_array($type, ['bool', 'checkbox', 'switch'], true) => [ValueType::Bool, FieldType::Checkbox, [self::CHECKED => self::CHECKED]],
            $type === 'datetime' => ($config['dateType'] ?? 'datetime') === 'date'
                ? [ValueType::Date, FieldType::Date, []]
                : [ValueType::Datetime, FieldType::Datetime, []],
            \in_array($type, ['int', 'float'], true) => [ValueType::Number, FieldType::Number, []],
            $type === 'html' => [ValueType::String, FieldType::Textarea, []],
            default => [ValueType::String, FieldType::Text, []],
        };
    }

    /**
     * @return array<string, string>
     */
    private static function options(mixed $options): array
    {
        $result = [];
        foreach (\is_array($options) ? $options : [] as $option) {
            if (\is_array($option) && \is_scalar($option['value'] ?? null) && (string) $option['value'] !== '') {
                $result[(string) $option['value']] = self::label($option['label'] ?? null) ?? (string) $option['value'];
            }
        }

        return $result;
    }

    /**
     * Label in en-GB, else the first one.
     */
    private static function label(mixed $label): ?string
    {
        if (\is_string($label) && $label !== '') {
            return $label;
        }
        if (!\is_array($label)) {
            return null;
        }
        foreach (['en-GB', ...array_keys($label)] as $locale) {
            if (\is_string($label[$locale] ?? null) && $label[$locale] !== '') {
                return $label[$locale];
            }
        }

        return null;
    }
}
