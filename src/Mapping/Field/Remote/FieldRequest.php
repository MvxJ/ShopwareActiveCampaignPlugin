<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Remote;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;

/**
 * A custom contact field to create in ActiveCampaign.
 */
final readonly class FieldRequest
{
    public string $perstag;

    /**
     * @param array<string, string> $options value => label (dropdown, multiselect, radio, checkbox)
     * @param list<int>             $listIds empty = all lists
     */
    public function __construct(
        public string $title,
        public FieldType $type,
        ?string $perstag = null,
        public array $options = [],
        public array $listIds = [],
    ) {
        if (trim($title) === '') {
            throw new \InvalidArgumentException('The field needs a title.');
        }
        $this->perstag = Perstag::normalize($perstag !== null && trim($perstag) !== '' ? $perstag : $title);
        if ($this->perstag === '') {
            throw new \InvalidArgumentException('The personalization tag must contain letters or digits.');
        }
    }

    public static function hasOptions(FieldType $type): bool
    {
        return \in_array($type, [FieldType::Dropdown, FieldType::Multiselect, FieldType::Radio, FieldType::Checkbox], true);
    }

    /**
     * @param array<mixed> $data {title, type, perstag?, options?: [{value, label}], listIds?: [int]}
     */
    public static function fromArray(array $data): self
    {
        $type = FieldType::tryFrom(\is_string($data['type'] ?? null) ? $data['type'] : '');
        if ($type === null) {
            throw new \InvalidArgumentException('Unknown field type.');
        }

        $options = [];
        foreach (\is_array($data['options'] ?? null) ? $data['options'] : [] as $option) {
            if (\is_array($option) && \is_scalar($option['value'] ?? null) && (string) $option['value'] !== '') {
                $value = (string) $option['value'];
                $options[$value] = \is_scalar($option['label'] ?? null) && (string) $option['label'] !== '' ? (string) $option['label'] : $value;
            }
        }

        $listIds = [];
        foreach (\is_array($data['listIds'] ?? null) ? $data['listIds'] : [] as $listId) {
            if (is_numeric($listId) && (int) $listId > 0) {
                $listIds[] = (int) $listId;
            }
        }

        return new self(
            \is_string($data['title'] ?? null) ? $data['title'] : '',
            $type,
            \is_string($data['perstag'] ?? null) ? $data['perstag'] : null,
            self::hasOptions($type) ? $options : [],
            array_values(array_unique($listIds)),
        );
    }
}
