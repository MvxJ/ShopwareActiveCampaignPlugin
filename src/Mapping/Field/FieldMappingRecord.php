<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field;

/**
 * Active field mapping as used by payload builders. Ids are hex.
 */
final readonly class FieldMappingRecord
{
    /**
     * @param list<array{type: string, options?: array<string, mixed>}> $transformations
     */
    public function __construct(
        public string $id,
        public TargetObject $targetObject,
        public string $targetField,
        public SourceType $sourceType,
        public ?string $sourcePath,
        public array $transformations,
        public MappingDirection $direction,
        public int $position,
    ) {
    }
}
