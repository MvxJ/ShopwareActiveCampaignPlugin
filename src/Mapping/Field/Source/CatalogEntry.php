<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Source;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Mapping\Field\SourceType;

/**
 * A Shopware value that field mappings can read. $label is a snippet key of the administration
 * for static entries and the custom field label for custom fields.
 */
final readonly class CatalogEntry
{
    /**
     * @param array<string, string> $options value => label (selects)
     */
    public function __construct(
        public string $path,
        public SourceType $sourceType,
        public ValueType $valueType,
        public FieldType $suggestedType,
        public string $group,
        public ?string $label = null,
        public array $options = [],
        public bool $recipients = false,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'path' => $this->path,
            'sourceType' => $this->sourceType->value,
            'valueType' => $this->valueType->value,
            'suggestedType' => $this->suggestedType->value,
            'group' => $this->group,
            'label' => $this->label,
            'options' => array_map(
                static fn (int|string $value, string $label): array => ['value' => (string) $value, 'label' => $label],
                array_keys($this->options),
                array_values($this->options),
            ),
            'recipients' => $this->recipients,
            'inbound' => SourceCatalog::isInboundWritable($this->sourceType, $this->path),
        ];
    }
}
