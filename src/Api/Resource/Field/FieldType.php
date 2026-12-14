<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Field;

enum FieldType: string
{
    case Text = 'text';
    case Textarea = 'textarea';
    case Date = 'date';
    case Datetime = 'datetime';
    case Dropdown = 'dropdown';
    case Multiselect = 'multiselect';
    case Radio = 'radio';
    case Checkbox = 'checkbox';
    case Hidden = 'hidden';
    case Number = 'number';
    case Currency = 'currency';
}
