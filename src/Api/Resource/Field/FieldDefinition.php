<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Field;

/**
 * Body of POST /fields.
 */
final readonly class FieldDefinition
{
    public function __construct(
        public string $title,
        public FieldType $type,
        public ?string $personalizationTag = null,
        public ?string $description = null,
        public bool $required = false,
        public bool $visible = true,
    ) {
    }

    /**
     * @return array{field: array<string, mixed>}
     */
    public function toArray(): array
    {
        $field = [
            'title' => $this->title,
            'type' => $this->type->value,
            'isrequired' => $this->required ? 1 : 0,
            'visible' => $this->visible ? 1 : 0,
        ];

        if ($this->personalizationTag !== null) {
            $field['perstag'] = $this->personalizationTag;
        }

        if ($this->description !== null) {
            $field['descript'] = $this->description;
        }

        return ['field' => $field];
    }
}
