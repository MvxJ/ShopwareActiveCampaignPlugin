<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Definition;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;

/**
 * Input type of a form field. Standard targets have a fixed type; custom fields take theirs from
 * the ActiveCampaign field type (cached field metadata).
 */
enum FormFieldType: string
{
    case Email = 'email';
    case Text = 'text';
    case Tel = 'tel';
    case Textarea = 'textarea';
    case Select = 'select';
    case Radio = 'radio';
    case Checkbox = 'checkbox';
    case Date = 'date';

    public static function fromRemote(?FieldType $type): ?self
    {
        return match ($type) {
            FieldType::Textarea => self::Textarea,
            FieldType::Date, FieldType::Datetime => self::Date,
            FieldType::Dropdown => self::Select,
            FieldType::Radio => self::Radio,
            FieldType::Checkbox, FieldType::Multiselect => self::Checkbox,
            FieldType::Hidden => null,
            default => self::Text,
        };
    }

    public function hasOptions(): bool
    {
        return \in_array($this, [self::Select, self::Radio, self::Checkbox], true);
    }

    /**
     * @return positive-int
     */
    public function maxLength(): int
    {
        return $this === self::Textarea ? 2000 : 255;
    }
}
