<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Remote;

use Mvx\ActiveCampaign\Api\Resource\Field\Field;
use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;

/**
 * A cached ActiveCampaign custom contact field of a connection.
 */
final readonly class RemoteField
{
    /**
     * @param array<string, string> $options value => label
     * @param list<int>             $listIds 0 = all lists
     */
    public function __construct(
        public int $id,
        public string $title,
        public ?FieldType $type,
        public string $perstag,
        public array $options = [],
        public array $listIds = [],
    ) {
    }

    public static function fromField(Field $field): self
    {
        $options = [];
        foreach ($field->options as $option) {
            $options[$option->value] = $option->label;
        }

        return new self($field->id, $field->title, $field->type, $field->personalizationTag, $options, $field->listIds);
    }

    /**
     * @return array{id: int, title: string, type: string|null, perstag: string, options: list<array{value: string, label: string}>, listIds: list<int>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'type' => $this->type?->value,
            'perstag' => $this->perstag,
            'options' => array_map(
                static fn (int|string $value, string $label): array => ['value' => (string) $value, 'label' => $label],
                array_keys($this->options),
                array_values($this->options),
            ),
            'listIds' => $this->listIds,
        ];
    }
}
