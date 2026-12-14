<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Sync\Engine;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Resource\Contact\ContactPayload;
use Mvx\ActiveCampaign\Sync\Engine\RemoteWriterInterface;
use Mvx\ActiveCampaign\Sync\Engine\WriteResult;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;

/**
 * Writes contacts through the real API client (contact/sync), so requests reach the
 * FakeActiveCampaign. Errors and hooks come from the FakeContactProcessor.
 */
final readonly class FakeContactWriter implements RemoteWriterInterface
{
    public function __construct(
        private FakeContactProcessor $processor,
    ) {
    }

    public function entity(): SyncEntity
    {
        return SyncEntity::Customer;
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::Contact;
    }

    public function write(ActiveCampaignClient $client, SyncStateKey $key, array $payload, ?SyncStateRecord $state): WriteResult
    {
        ++$this->processor->writes;
        if ($this->processor->beforeWrite !== null) {
            ($this->processor->beforeWrite)($key);
        }

        if (isset($this->processor->errors[$key->entityId])) {
            throw $this->processor->errors[$key->entityId];
        }

        $contact = $client->contacts()->sync(new ContactPayload(
            \is_string($payload['email'] ?? null) ? $payload['email'] : '',
            \is_string($payload['firstName'] ?? null) ? $payload['firstName'] : null,
            \is_string($payload['lastName'] ?? null) ? $payload['lastName'] : null,
        ));

        return new WriteResult((string) $contact->id, ['listIds' => ['1']]);
    }
}
