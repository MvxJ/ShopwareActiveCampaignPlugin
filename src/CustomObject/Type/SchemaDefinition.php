<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Type;

/**
 * Private custom object schema of a type: slug (unique per ActiveCampaign account), labels, fields
 * and the relation to the primary contact (one contact per record).
 */
final readonly class SchemaDefinition
{
    public const CONTACT_RELATIONSHIP = 'primary-contact';

    /**
     * @param list<FieldDefinition> $fields
     */
    public function __construct(
        public string $slug,
        public string $singularLabel,
        public string $pluralLabel,
        public string $description,
        public array $fields,
    ) {
    }

    /**
     * Body of POST customObjects/schemas.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'slug' => $this->slug,
            'labels' => ['singular' => $this->singularLabel, 'plural' => $this->pluralLabel],
            'description' => $this->description,
            'fields' => array_map(static fn (FieldDefinition $field): array => $field->toArray(), $this->fields),
            'relationships' => [self::relationship()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function relationship(): array
    {
        return ['id' => self::CONTACT_RELATIONSHIP, 'namespace' => 'contacts', 'hasMany' => false];
    }
}
