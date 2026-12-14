<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Definition;

/**
 * One field of a native form: the ActiveCampaign target (email, firstName, lastName, phone or
 * field:<id>), its input type and options. No values, so it can be part of a cached page.
 */
final readonly class FormFieldDefinition
{
    public const WIDTHS = ['full', 'half'];

    /**
     * @param array<string, string> $options value => label (select, radio, checkbox)
     */
    public function __construct(
        public string $target,
        public FormFieldType $type,
        public string $label,
        public string $placeholder = '',
        public bool $required = false,
        public string $width = 'full',
        public array $options = [],
    ) {
    }

    /**
     * Custom field id of a field:<id> target, null for the standard targets.
     */
    public function remoteFieldId(): ?int
    {
        return str_starts_with($this->target, 'field:') ? (int) substr($this->target, 6) : null;
    }

    public function autocomplete(): ?string
    {
        return match ($this->target) {
            'email' => 'email',
            'firstName' => 'given-name',
            'lastName' => 'family-name',
            'phone' => 'tel',
            default => null,
        };
    }

    /**
     * @return array{target: string, type: string, label: string, placeholder: string, required: bool, width: string, autocomplete: ?string, options: list<array{value: string, label: string}>}
     */
    public function toArray(): array
    {
        return [
            'target' => $this->target,
            'type' => $this->type->value,
            'label' => $this->label,
            'placeholder' => $this->placeholder,
            'required' => $this->required,
            'width' => $this->width,
            'autocomplete' => $this->autocomplete(),
            'options' => array_map(
                static fn (int|string $value, string $label): array => ['value' => (string) $value, 'label' => $label],
                array_keys($this->options),
                array_values($this->options),
            ),
        ];
    }
}
