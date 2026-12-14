<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Type;

/**
 * One field of a custom object schema. The id is the key of the value in a record and can never
 * change once the schema exists in ActiveCampaign; neither can the type.
 */
final readonly class FieldDefinition
{
    public const TEXT = 'text';
    public const TEXTAREA = 'textarea';
    public const NUMBER = 'number';
    public const DATETIME = 'datetime';
    public const DROPDOWN = 'dropdown';

    /**
     * @param list<string> $options values of a dropdown
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $type = self::TEXT,
        public bool $required = false,
        public ?int $scale = null,
        public array $options = [],
    ) {
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) !== 1) {
            throw new \InvalidArgumentException(\sprintf('Invalid custom object field id "%s".', $id));
        }
    }

    /**
     * ActiveCampaign treats "-" and "_" in field ids as the same character.
     */
    public function normalizedId(): string
    {
        return strtolower(str_replace('-', '_', $this->id));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $field = [
            'id' => $this->id,
            'labels' => ['singular' => $this->label, 'plural' => $this->label],
            'type' => $this->type,
            'isRequired' => $this->required,
        ];
        if ($this->scale !== null) {
            $field['scale'] = $this->scale;
        }
        if ($this->options !== []) {
            $field['options'] = array_map(static fn (string $option): array => ['value' => $option], $this->options);
        }

        return $field;
    }
}
