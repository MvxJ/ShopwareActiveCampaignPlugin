<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field;

use Mvx\ActiveCampaign\Mapping\Field\Source\SourceCatalog;
use Mvx\ActiveCampaign\Mapping\Field\Source\ValueType;
use Mvx\ActiveCampaign\Mapping\Field\Transform\TargetValueFormatter;
use Mvx\ActiveCampaign\Mapping\Field\Transform\TransformationType;

/**
 * Value of one mapping for one record: source value (or the constant), the transformations in
 * order, then the target formatter of the ActiveCampaign field type. Pure; the same for every
 * target object (contact now, accounts and deals later).
 */
final class FieldValueResolver
{
    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $sources source values keyed by path
     */
    public static function resolve(FieldMappingRecord $mapping, array $sources): ?string
    {
        if ($mapping->sourceType === SourceType::Constant) {
            $value = $mapping->sourcePath;
            $valueType = ValueType::String;
        } else {
            $value = $mapping->sourcePath === null ? null : ($sources[$mapping->sourcePath] ?? null);
            $valueType = $mapping->sourcePath === null ? ValueType::Auto : SourceCatalog::valueType($mapping->sourcePath);
        }

        foreach ($mapping->transformations as $transformation) {
            $type = TransformationType::tryFrom($transformation['type']);
            if ($type !== null) {
                $value = $type->apply($value, $transformation['options'] ?? []);
            }
        }

        return TargetValueFormatter::format($value, $valueType, $mapping->targetFieldType);
    }

    /**
     * Source paths the mappings read (constants read none).
     *
     * @param list<FieldMappingRecord> $mappings
     *
     * @return list<string>
     */
    public static function paths(array $mappings): array
    {
        $paths = [];
        foreach ($mappings as $mapping) {
            if ($mapping->sourceType !== SourceType::Constant && $mapping->sourcePath !== null) {
                $paths[$mapping->sourcePath] = true;
            }
        }

        return array_keys($paths);
    }
}
