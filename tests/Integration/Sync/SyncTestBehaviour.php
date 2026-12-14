<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Sync;

use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Shopware\Core\Content\Test\Product\ProductBuilder;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Stub\Framework\IdsCollection;
use Shopware\Core\Test\TestDefaults;

/**
 * Records, connections and sync state for tests of the sync data model. Use together with
 * IntegrationTestBehaviour, ConnectionTestBehaviour and OrderFixture.
 */
trait SyncTestBehaviour
{
    private function store(): SyncStateStore
    {
        $store = static::getContainer()->get(SyncStateStore::class);
        static::assertInstanceOf(SyncStateStore::class, $store);

        return $store;
    }

    /**
     * @return EntityRepository<EntityCollection<Entity>>
     */
    private function repo(string $entityName): EntityRepository
    {
        $repository = static::getContainer()->get($entityName . '.repository');
        static::assertInstanceOf(EntityRepository::class, $repository);

        /** @var EntityRepository<EntityCollection<Entity>> $repository */
        return $repository;
    }

    /**
     * @param list<string> $salesChannelIds
     */
    private function newConnection(array $salesChannelIds = []): string
    {
        $id = Uuid::randomHex();
        Context::createDefaultContext()->scope(Context::SYSTEM_SCOPE, fn (Context $context) => $this->repo('activecampaign_connection')->create(
            [[
                'id' => $id,
                'name' => 'Sync test',
                'apiUrl' => 'https://sync.api-us1.com',
                'salesChannels' => array_map(static fn (string $salesChannelId): array => ['id' => $salesChannelId], $salesChannelIds),
            ]],
            $context,
        ));

        return $id;
    }

    private function newCustomerId(): string
    {
        $id = Uuid::randomHex();
        $this->repo('customer')->create([[
            'id' => $id,
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'groupId' => TestDefaults::FALLBACK_CUSTOMER_GROUP,
            'defaultPaymentMethodId' => $this->getValidPaymentMethodId(),
            'defaultBillingAddressId' => $id,
            'defaultShippingAddressId' => $id,
            'addresses' => [[
                'id' => $id,
                'customerId' => $id,
                'countryId' => $this->getValidCountryId(),
                'salutationId' => $this->getValidSalutationId(),
                'firstName' => 'Max',
                'lastName' => 'Mustermann',
                'street' => 'Musterstraße 1',
                'zipcode' => '12345',
                'city' => 'Schöppingen',
            ]],
            'customerNumber' => 'AC-' . substr($id, 0, 8),
            'email' => 'ac-' . $id . '@example.com',
            'password' => 'shopware-password',
            'firstName' => 'Max',
            'lastName' => 'Mustermann',
            'salutationId' => $this->getValidSalutationId(),
        ]], Context::createDefaultContext());

        return $id;
    }

    private function newNewsletterRecipientId(): string
    {
        $id = Uuid::randomHex();
        $this->repo('newsletter_recipient')->create([[
            'id' => $id,
            'email' => 'nl-' . $id . '@example.com',
            'status' => 'direct',
            'hash' => Uuid::randomHex(),
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'languageId' => Defaults::LANGUAGE_SYSTEM,
        ]], Context::createDefaultContext());

        return $id;
    }

    private function newProductId(): string
    {
        $ids = new IdsCollection();
        $number = 'ac-' . Uuid::randomHex();
        /** @var array<string, mixed> $product */
        $product = (new ProductBuilder($ids, $number))->price(10.0)->build();
        $this->repo('product')->create([$product], Context::createDefaultContext());

        return $ids->get($number);
    }

    private function newOrderId(): string
    {
        $id = Uuid::randomHex();
        $context = Context::createDefaultContext();
        $this->repo('order')->create($this->getOrderData($id, $context), $context);

        return $id;
    }

    private function key(SyncEntity $entity, string $entityId, string $connectionId, RemoteType $remoteType = RemoteType::Contact): SyncStateKey
    {
        return new SyncStateKey($entity, $entityId, $connectionId, $remoteType);
    }

    private function stateRows(SyncEntity $entity, string $entityId): int
    {
        return $this->countRows(
            'SELECT COUNT(*) FROM `activecampaign_sync_state` WHERE `entity_name` = ? AND `entity_id` = ?',
            [$entity->value, Uuid::fromHexToBytes($entityId)],
        );
    }
}
