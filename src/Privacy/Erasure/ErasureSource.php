<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

/**
 * What started an erasure: the delete of the customer in Shopware, the administration action
 * "Erase ActiveCampaign data" or the console command.
 */
enum ErasureSource: string
{
    case CustomerDelete = 'customer_delete';
    case Admin = 'admin';
    case Cli = 'cli';
}
