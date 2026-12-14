<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Source;

/**
 * Kind of a source value; decides how the target formatter writes it.
 */
enum ValueType: string
{
    case String = 'string';
    case Number = 'number';
    /** integer cents of the default currency (Cents) */
    case Money = 'money';
    case Date = 'date';
    case Datetime = 'datetime';
    case Bool = 'bool';
    /** one option value of a select */
    case Option = 'option';
    /** several values (tags, multi selects, VAT ids) */
    case List = 'list';
    /** type known only from the value (custom fields) */
    case Auto = 'auto';
}
