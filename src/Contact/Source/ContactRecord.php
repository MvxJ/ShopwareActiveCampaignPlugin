<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Source;

use Mvx\ActiveCampaign\Sync\State\SyncEntity;

/**
 * Data of a customer or newsletter recipient that the contact payload is built from. Ids are hex.
 * $newsletterStatus is the status of the recipient with the same e-mail address in the same sales
 * channel (for customers) or the recipient's own status. $phone is the raw number of the default
 * billing address; $countryIso is the address's country, else the sales channel's (phone
 * normalisation).
 */
final readonly class ContactRecord
{
    public function __construct(
        public SyncEntity $entity,
        public string $entityId,
        public string $salesChannelId,
        public string $email,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $phone = null,
        public ?string $languageId = null,
        public ?string $customerGroupId = null,
        public bool $guest = false,
        public ?string $newsletterStatus = null,
        public bool $ownedByCustomer = false,
        public ?string $countryIso = null,
    ) {
    }

    public function isCustomer(): bool
    {
        return $this->entity === SyncEntity::Customer;
    }
}
