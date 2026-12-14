<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Contact;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Contact\Remote\ContactIdResolver;

/**
 * ActiveCampaign contact of a customer or guest for accounts and deals; see ContactIdResolver.
 */
final readonly class CrmContactResolver
{
    public function __construct(
        private ContactIdResolver $contacts,
    ) {
    }

    public function resolve(ActiveCampaignClient $client, string $connectionId, ?string $customerId, string $email): int
    {
        return $this->contacts->resolve($client, $connectionId, $customerId, $email);
    }
}
