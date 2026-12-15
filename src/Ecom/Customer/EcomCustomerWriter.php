<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Customer;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomCustomerPayload;
use Mvx\ActiveCampaign\Sync\Engine\RemoteWriterInterface;
use Mvx\ActiveCampaign\Sync\Engine\WriteResult;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;

/**
 * Writes one e-commerce customer, safe to repeat: PUT on the known id (404: go on), else the customer
 * with our external id is updated, else one is created. When the create fails because the address
 * is already taken in the DeepData connection (another guest record of the same person), that
 * customer is adopted: several Shopware customers then share one remote id.
 *
 * A customer adopted from another integration (migration, remote references `legacy` and
 * `legacyExternalId`) keeps that integration's external id.
 *
 * @todo sandbox: the 422 of a duplicate e-mail address
 */
final readonly class EcomCustomerWriter implements RemoteWriterInterface
{
    public function entity(): SyncEntity
    {
        return SyncEntity::Customer;
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::EcomCustomer;
    }

    public function write(ActiveCampaignClient $client, SyncStateKey $key, array $payload, ?SyncStateRecord $state): WriteResult
    {
        return new WriteResult((string) $this->upsert($client, self::request($payload, $state), $state?->remoteId));
    }

    /**
     * @return int id of the e-commerce customer
     */
    public function upsert(ActiveCampaignClient $client, EcomCustomerPayload $request, ?string $remoteId): int
    {
        $customers = $client->ecomCustomers();
        if (is_numeric($remoteId)) {
            try {
                return $customers->update((int) $remoteId, $request)->id;
            } catch (NotFoundException) {
                // deleted in ActiveCampaign meanwhile
            }
        }

        $existing = $customers->findByExternalId($request->connectionId, $request->externalId);
        if ($existing !== null) {
            return $customers->update($existing->id, $request)->id;
        }

        try {
            return $customers->create($request)->id;
        } catch (ValidationException $error) {
            $owner = $customers->findByEmail($request->connectionId, $request->email);
            if ($owner === null) {
                throw $error;
            }

            return $owner->id;
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function request(array $payload, ?SyncStateRecord $state = null): EcomCustomerPayload
    {
        $legacyExternalId = ($state?->remoteRefs['legacy'] ?? false) === true && \is_string($state->remoteRefs['legacyExternalId'] ?? null)
            ? $state->remoteRefs['legacyExternalId'] : '';

        return new EcomCustomerPayload(
            is_numeric($payload['connectionid'] ?? null) ? (int) $payload['connectionid'] : 0,
            $legacyExternalId !== '' ? $legacyExternalId : (\is_string($payload['externalid'] ?? null) ? $payload['externalid'] : ''),
            \is_string($payload['email'] ?? null) ? $payload['email'] : '',
            ($payload['acceptsMarketing'] ?? false) === true,
        );
    }
}
