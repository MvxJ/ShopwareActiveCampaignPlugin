<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State;

/**
 * Kind of ActiveCampaign object a sync state row tracks. A Shopware record can have one row per
 * connection and remote type (e.g. a customer as contact and as DeepData e-commerce customer).
 */
enum RemoteType: string
{
    case Contact = 'contact';
    case EcomCustomer = 'ecom_customer';
    case EcomOrder = 'ecom_order';
    case Product = 'product';
    case Account = 'account';
    case Deal = 'deal';
    case CustomObjectRecord = 'custom_object';
}
