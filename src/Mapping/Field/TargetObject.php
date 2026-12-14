<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field;

/**
 * ActiveCampaign object a field mapping writes to (or reads from).
 */
enum TargetObject: string
{
    case Contact = 'contact';
    case Account = 'account';
    case Deal = 'deal';
    case EcomCustomer = 'ecom_customer';
    case EcomOrder = 'ecom_order';
}
