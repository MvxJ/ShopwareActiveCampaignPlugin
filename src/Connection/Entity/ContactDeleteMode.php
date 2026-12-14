<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Entity;

/**
 * What happens to the ActiveCampaign contact when its customer or newsletter recipient is deleted
 * in Shopware. Anonymising and keeping the contact unsubscribed come with the privacy module.
 */
enum ContactDeleteMode: string
{
    case Delete = 'delete';
    case Keep = 'keep';
}
