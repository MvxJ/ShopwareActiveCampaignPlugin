<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field;

/**
 * Kind of Shopware value a field mapping reads. The source path depends on it, e.g.
 * `customer.firstName`, `customer.customFields.loyalty`, `aggregate.lifetimeValue`,
 * `context.salesChannelName`; a constant stores its value in the source path.
 */
enum SourceType: string
{
    case Field = 'field';
    case CustomField = 'custom_field';
    case Aggregate = 'aggregate';
    case Context = 'context';
    case Constant = 'constant';
}
