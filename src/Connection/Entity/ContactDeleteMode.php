<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Entity;

/**
 * What happens to the ActiveCampaign contact when its customer or newsletter recipient is deleted
 * in Shopware or erased with the privacy action. Anonymise replaces the e-mail address and blanks the
 * personal fields of the contact and the e-commerce customer; orders stay for the revenue reports.
 */
enum ContactDeleteMode: string
{
    case Delete = 'delete';
    case Anonymize = 'anonymize';
    case Keep = 'keep';
}
