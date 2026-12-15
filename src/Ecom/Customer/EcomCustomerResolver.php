<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Customer;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Engine\PermanentSyncException;
use Mvx\ActiveCampaign\Sync\Engine\RecordLock;
use Mvx\ActiveCampaign\Sync\Payload\BuiltPayload;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Shopware\Core\Framework\Context;

/**
 * The e-commerce customer an order or a cart belongs to, created on demand under the customer's
 * record lock, so an order never waits for the customer's own message and two workers never
 * create it twice. The customer's sync state is updated with the hash of its regular payload
 * (PayloadFactory), so its own message finds it unchanged and sends nothing.
 */
final readonly class EcomCustomerResolver
{
    public function __construct(
        private ConnectionResolver $connections,
        private PayloadFactory $payloads,
        private SyncStateStore $store,
        private RecordLock $lock,
        private EcomCustomerWriter $writer,
    ) {
    }

    /**
     * The customer's payload (also for the consent check of carts), or null when it cannot be built.
     */
    public function payload(string $connectionId, string $customerId): BuiltPayload|string
    {
        $connection = $this->connections->get($connectionId, Context::createCLIContext());
        if ($connection === null) {
            return 'connection_inactive';
        }
        $built = $this->payloads->build(SyncEntity::Customer, RemoteType::EcomCustomer, [$customerId], $connection, Context::createCLIContext())[$customerId] ?? null;

        return $built instanceof BuiltPayload ? $built : ($built === null ? 'no_customer' : $built->code);
    }

    /**
     * @throws PermanentSyncException when the customer cannot be sent (no e-mail, no DeepData connection)
     *
     * @return int id of the e-commerce customer
     */
    public function ensure(ActiveCampaignClient $client, string $connectionId, string $customerId, ?BuiltPayload $built = null): int
    {
        $built ??= $this->payload($connectionId, $customerId);
        if (!$built instanceof BuiltPayload) {
            throw new PermanentSyncException('ecom_customer_' . $built, 'The e-commerce customer cannot be sent: ' . $built . '.');
        }

        $key = new SyncStateKey(SyncEntity::Customer, $customerId, $connectionId, RemoteType::EcomCustomer);
        $lock = $this->lock->acquireBlocking($key);
        try {
            $state = $this->store->find($key);
            if (is_numeric($state?->remoteId) && $state->payloadHash === $built->hash) {
                return (int) $state->remoteId;
            }
            $id = $this->writer->upsert($client, EcomCustomerWriter::request($built->payload, $state), $state?->remoteId);
            $this->store->markSynced($key, (string) $id, [], $built->hash, new \DateTimeImmutable());

            return $id;
        } finally {
            $lock->release();
        }
    }
}
