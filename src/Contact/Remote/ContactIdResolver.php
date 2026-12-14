<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Remote;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Resource\Contact\ContactPayload;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;

/**
 * ActiveCampaign contact id of a customer or guest for objects related to a contact (CRM accounts
 * and deals, custom object records): the contact id of the customer's contact sync, else
 * contact/sync with the e-mail only (finds or creates the contact without changing its fields, like
 * the Flow Builder actions). Customers whose contact sync has not run yet are covered, so these
 * writes do not depend on the order of the queue.
 */
final readonly class ContactIdResolver
{
    public function __construct(
        private SyncStateStore $store,
    ) {
    }

    public function resolve(ActiveCampaignClient $client, string $connectionId, ?string $customerId, string $email): int
    {
        if ($customerId !== null && $customerId !== '') {
            $state = $this->store->find(new SyncStateKey(SyncEntity::Customer, $customerId, $connectionId, RemoteType::Contact));
            if (is_numeric($state?->remoteId)) {
                return (int) $state->remoteId;
            }
        }

        return $client->contacts()->sync(new ContactPayload($email))->id;
    }
}
