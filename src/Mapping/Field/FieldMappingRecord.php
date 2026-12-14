<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;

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
        public ?FieldType $targetFieldType = null,
    ) {
    }

    /**
     * ActiveCampaign custom field id of a `field:<id>` target, null for standard targets.
     */
    public function remoteFieldId(): ?int
    {
        return preg_match('/^field:([1-9]\d*)$/', $this->targetField, $match) === 1 ? (int) $match[1] : null;
    }
}
