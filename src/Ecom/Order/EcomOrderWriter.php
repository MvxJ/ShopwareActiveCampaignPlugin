<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Order;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomOrderClient;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomOrderPayload;
use Mvx\ActiveCampaign\Ecom\Cart\CartLock;
use Mvx\ActiveCampaign\Ecom\Cart\CartStore;
use Mvx\ActiveCampaign\Ecom\Customer\EcomCustomerResolver;
use Mvx\ActiveCampaign\Sync\Engine\RemoteWriterInterface;
use Mvx\ActiveCampaign\Sync\Engine\WriteResult;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;

/**
 * Writes one e-commerce order, safe to repeat:
 *
 *  1. the e-commerce customer (EcomCustomerResolver, under the customer's lock);
 *  2. a known order: PUT on its id (404: go on);
 *  3. an order placed from a cart that was sent as abandoned: PUT on the cart's id with the order's
 *     external id, under the cart's lock. ActiveCampaign converts the cart into this order (state
 *     recovered); no other order is touched;
 *  4. else the order with our external id is updated, or one is created.
 *
 * A cancelled order in mode delete is deleted (404 counts as done). Remote references:
 * `customerId`, `cartId` (converted cart), `deleted`.
 *
 * Orders adopted from another integration (migration, references `legacy` and `legacyExternalId`)
 * keep the external id of that integration on every update and are never deleted in ActiveCampaign:
 * a delete only marks them deleted locally.
 */
final readonly class EcomOrderWriter implements RemoteWriterInterface
{
    public function __construct(
        private EcomCustomerResolver $customers,
        private CartStore $carts,
        private CartLock $cartLock,
    ) {
    }

    public function entity(): SyncEntity
    {
        return SyncEntity::Order;
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::EcomOrder;
    }

    public function write(ActiveCampaignClient $client, SyncStateKey $key, array $payload, ?SyncStateRecord $state): WriteResult
    {
        $orders = $client->ecomOrders();
        $order = \is_array($payload['order'] ?? null) ? $payload['order'] : [];
        $remoteId = is_numeric($state?->remoteId) && ($state->remoteRefs['deleted'] ?? false) !== true ? (int) $state->remoteId : null;

        $legacy = ($state?->remoteRefs['legacy'] ?? false) === true;
        if ($legacy && \is_string($state->remoteRefs['legacyExternalId'] ?? null) && $state->remoteRefs['legacyExternalId'] !== '') {
            $order['externalid'] = $state->remoteRefs['legacyExternalId'];
        }

        if (($payload['delete'] ?? false) === true) {
            if ($legacy) {
                return new WriteResult(null, ['deleted' => true, 'cartId' => null]);
            }
            $remoteId ??= $orders->findByExternalId(is_numeric($order['connectionid'] ?? null) ? (int) $order['connectionid'] : 0, $key->entityId)?->id;
            if ($remoteId !== null) {
                try {
                    $orders->delete($remoteId);
                } catch (NotFoundException) {
                    // already gone
                }
            }

            return new WriteResult(null, ['deleted' => true, 'cartId' => null]);
        }

        $customerId = $this->customers->ensure($client, $key->connectionId, \is_string($payload['customerId'] ?? null) ? $payload['customerId'] : '');
        $request = EcomOrderRequest::fromPayload($order, $customerId);
        $refs = ['customerId' => $customerId, 'deleted' => null];

        if ($remoteId !== null) {
            $id = $this->update($orders, $remoteId, $request);
            if ($id !== null) {
                return new WriteResult((string) $id, $refs);
            }
        }

        $cart = $this->carts->sentCartOfOrder($key->entityId, $key->connectionId);
        if ($cart !== null && is_numeric($cart->remoteId)) {
            $lock = $this->cartLock->acquire($cart->id, true);
            try {
                $id = $this->update($orders, (int) $cart->remoteId, $request);
            } finally {
                $lock?->release();
            }
            if ($id !== null) {
                return new WriteResult((string) $id, $refs + ['cartId' => $cart->id]);
            }
        }

        $existing = $orders->findByExternalId($request->connectionId, $key->entityId);
        $id = $existing !== null ? $this->update($orders, $existing->id, $request) : null;

        return new WriteResult((string) ($id ?? $orders->create($request)->id), $refs);
    }

    private function update(EcomOrderClient $orders, int $id, EcomOrderPayload $request): ?int
    {
        try {
            return $orders->update($id, $request)->id;
        } catch (NotFoundException) {
            return null;
        }
    }
}
