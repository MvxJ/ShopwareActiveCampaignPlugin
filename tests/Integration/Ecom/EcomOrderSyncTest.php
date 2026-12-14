<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Ecom;

use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Ecom\Customer\EcomCustomerBuilder;
use Mvx\ActiveCampaign\Ecom\Customer\EcomCustomerResolver;
use Mvx\ActiveCampaign\Ecom\Customer\EcomCustomerWriter;
use Mvx\ActiveCampaign\Ecom\Delete\EcomDeleteReaction;
use Mvx\ActiveCampaign\Ecom\Order\EcomOrderBuilder;
use Mvx\ActiveCampaign\Ecom\Order\EcomOrderWriter;
use Mvx\ActiveCampaign\Ecom\Product\ProductLineEnricher;
use Mvx\ActiveCampaign\Indexer\Reindexer;
use Mvx\ActiveCampaign\Sync\Engine\RecordLock;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\Queue\SyncEcomCustomerMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncOrderMessage;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;

/**
 * Acceptance criteria of DeepData orders against a fake ActiveCampaign: the placed order with its
 * amounts, products, currency and links, state changes (shipped, cancelled, refunded), the
 * historical import, the e-commerce customer under its lock and the deletes.
 */
#[CoversClass(EcomCustomerBuilder::class)]
#[CoversClass(EcomCustomerWriter::class)]
#[CoversClass(EcomCustomerResolver::class)]
#[CoversClass(EcomOrderBuilder::class)]
#[CoversClass(EcomOrderWriter::class)]
#[CoversClass(ProductLineEnricher::class)]
#[CoversClass(EcomDeleteReaction::class)]
final class EcomOrderSyncTest extends TestCase
{
    use ConnectionTestBehaviour;
    use EcomTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    protected function setUp(): void
    {
        $this->setUpEcom();
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testPlacedOrderIsSentWithAmountsProductsAndLinks(): void
    {
        $shoe = $this->newCatalogProduct('ac-shoe-' . substr(Uuid::randomHex(), 0, 6));
        $order = $this->placeOrder([$shoe]);
        $this->runQueue();

        $calls = $this->calls();
        sort($calls);
        static::assertSame(['GET ecomCustomers', 'GET ecomOrders', 'POST ecomCustomers', 'POST ecomOrders'], $calls, 'customer once, order once');
        static::assertSame(['connectionid' => '100', 'externalid' => $order['customerId'], 'email' => $order['email'], 'acceptsMarketing' => '0'], $this->bodyOf('POST ecomCustomers'));

        $body = $this->bodyOf('POST ecomOrders');
        $customerId = (int) $this->state(SyncEntity::Customer, $order['customerId'], RemoteType::EcomCustomer)?->remoteId;
        static::assertSame($order['orderId'], $body['externalid']);
        static::assertSame(1, $body['source']);
        static::assertSame($customerId, $body['customerid']);
        static::assertSame(100, $body['connectionid']);
        static::assertSame('EUR', $body['currency']);
        static::assertSame(9499, $body['totalPrice'], '100 - 10 + 4.99 in cents');
        static::assertSame(1000, $body['discountAmount']);
        static::assertSame(499, $body['shippingAmount']);
        static::assertSame((int) round((94.99 - 94.99 / 1.19) * 100), $body['taxAmount']);
        static::assertSame([['name' => 'Winter sale', 'type' => 'order', 'discountAmount' => 1000]], $body['orderDiscounts']);
        static::assertIsString($body['shippingMethod']);

        $domain = $this->domainUrl();
        static::assertSame($domain . '/account/order/' . $order['deepLinkCode'], $body['orderUrl']);
        static::assertIsArray($body['orderProducts']);
        $product = $body['orderProducts'][0];
        static::assertIsArray($product);
        static::assertSame($shoe, $product['externalid'], 'variant id: the contract with the product catalog');
        static::assertSame(['Runner 0', 5000, 2, 'SKU-0'], [$product['name'], $product['price'], $product['quantity'], $product['sku']]);
        static::assertStringStartsWith('Shoes ac-shoe-', self::text($product['category'] ?? null));
        static::assertStringContainsString('media/ab/cd/ac-shoe-', self::text($product['imageUrl'] ?? null));
        static::assertStringStartsWith($domain . '/shoes/runner-ac-shoe-', self::text($product['productUrl'] ?? null));
        static::assertCount(1, $body['orderProducts'], 'the promotion is no product');

        // the customer's own message finds the customer unchanged
        $this->service(RecordLock::class);
        $this->processor()->process(SyncEntity::Customer, [$order['customerId']], remoteTypes: [RemoteType::EcomCustomer]);
        $this->runQueue();
        static::assertSame([], $this->calls());
    }

    public function testOrderInAnotherCurrencyIsSentInThatCurrency(): void
    {
        $currencyId = $this->newCurrency('PLN', 4.3);
        $order = $this->placeOrder([$this->newCatalogProduct('ac-pln-' . substr(Uuid::randomHex(), 0, 6))], ['currencyId' => $currencyId, 'currencyFactor' => 4.3]);
        $this->runQueue();

        $body = $this->bodyOf('POST ecomOrders');
        static::assertSame([$order['orderId'], 'PLN', 9499], [$body['externalid'], $body['currency'], $body['totalPrice']], 'amounts of the order, no conversion');
    }

    public function testShippedTransitionUpdatesTheOrderWithANewUpdateDate(): void
    {
        $order = $this->placeOrder([$this->newCatalogProduct('ac-ship-' . substr(Uuid::randomHex(), 0, 6))], ['orderDateTime' => self::utc('-2 hours')]);
        $this->runQueue();
        $remoteId = $this->state(SyncEntity::Order, $order['orderId'], RemoteType::EcomOrder)?->remoteId;
        static::assertNotNull($remoteId);
        $created = $this->activeCampaign->ecomOrders[(int) $remoteId]['externalUpdatedDate'] ?? null;

        $this->stateMachine()->transition(new Transition('order_delivery', $this->childId('order_delivery', $order['orderId']), 'ship', 'stateId'), Context::createDefaultContext());
        $this->runQueue();

        static::assertSame(['PUT ecomOrders/' . $remoteId], $this->calls(), 'the known order, the customer is unchanged');
        $updated = $this->bodyOf('PUT ecomOrders/' . $remoteId)['externalUpdatedDate'];
        static::assertIsString($updated);
        static::assertNotSame($created, $updated);
        static::assertGreaterThan(new \DateTimeImmutable('-1 minute'), new \DateTimeImmutable($updated));

        // a write without a state change sends nothing
        $this->repo('order')->update([['id' => $order['orderId'], 'customerComment' => 'ring twice']], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame([], $this->calls());
    }

    public function testCancelledAndRefundedOrdersAreZeroedOrDeleted(): void
    {
        $order = $this->placeOrder([$this->newCatalogProduct('ac-cancel-' . substr(Uuid::randomHex(), 0, 6))]);
        $this->runQueue();
        $remoteId = (int) $this->state(SyncEntity::Order, $order['orderId'], RemoteType::EcomOrder)?->remoteId;

        $this->stateMachine()->transition(new Transition('order', $order['orderId'], 'cancel', 'stateId'), Context::createDefaultContext());
        $this->runQueue();
        static::assertSame(['PUT ecomOrders/' . $remoteId], $this->calls());
        $body = $this->bodyOf('PUT ecomOrders/' . $remoteId);
        static::assertSame([0, 0, 0, 0], [$body['totalPrice'], $body['taxAmount'], $body['shippingAmount'], $body['discountAmount']]);
        static::assertNotEmpty($body['orderProducts'], 'the purchase history stays');

        // mode delete: a refunded payment deletes the order in ActiveCampaign
        $this->setConnectionColumn('ecom_cancelled_mode', 'delete');
        $refunded = $this->placeOrder([$this->newCatalogProduct('ac-refund-' . substr(Uuid::randomHex(), 0, 6))]);
        $this->runQueue();
        $refundedRemoteId = (int) $this->state(SyncEntity::Order, $refunded['orderId'], RemoteType::EcomOrder)?->remoteId;
        $transactionId = $this->childId('order_transaction', $refunded['orderId']);
        $this->stateMachine()->transition(new Transition('order_transaction', $transactionId, 'paid', 'stateId'), Context::createDefaultContext());
        $this->runQueue();
        $this->stateMachine()->transition(new Transition('order_transaction', $transactionId, 'refund', 'stateId'), Context::createDefaultContext());
        $this->runQueue();

        static::assertSame(['DELETE ecomOrders/' . $refundedRemoteId], $this->calls());
        static::assertArrayNotHasKey($refundedRemoteId, $this->activeCampaign->ecomOrders);
        static::assertTrue($this->state(SyncEntity::Order, $refunded['orderId'], RemoteType::EcomOrder)?->remoteRefs['deleted'] ?? false);

        // deleting the order in Shopware later sends no second delete
        $this->repo('order')->delete([['id' => $refunded['orderId']]], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame([], $this->calls());
    }

    public function testHistoricalImportSendsOlderOrdersAsSourceZeroWithinTheWindow(): void
    {
        $product = $this->newCatalogProduct('ac-hist-' . substr(Uuid::randomHex(), 0, 6));
        $recent = $this->placeOrder([$product], ['orderDateTime' => self::utc('-3 months')]);
        $old = $this->placeOrder([$product], ['orderDateTime' => self::utc('-30 months')]);
        $live = $this->placeOrder([$product]);
        // as if the orders were placed before the installation: no sync state, no messages
        $this->db()->executeStatement('DELETE FROM `activecampaign_sync_state`');
        $this->resetIndexing();
        $this->handled = [];

        $this->service(Reindexer::class)->reindex(['order']);
        $this->runQueue();

        $lanes = array_map(static fn (AbstractSyncRecordsMessage $message): string => $message->lane->value, [...$this->syncMessages(QueueName::LIVE, SyncOrderMessage::class), ...$this->syncMessages(QueueName::BULK, SyncOrderMessage::class)]);
        static::assertSame(['bulk'], array_values(array_unique($lanes)), 'record messages on the bulk lane (no bulk import for orders)');
        $sources = [];
        foreach ($this->activeCampaign->requests as $request) {
            if ($request['method'] === 'POST' && $request['path'] === 'ecomOrders') {
                $body = json_decode((string) $request['body'], true);
                static::assertIsArray($body);
                static::assertIsArray($body['ecomOrder']);
                $sources[self::text($body['ecomOrder']['externalid'] ?? null)] = $body['ecomOrder']['source'];
            }
        }
        static::assertSame(0, $sources[$recent['orderId']] ?? null, 'before the live sync: no automation');
        static::assertSame(1, $sources[$live['orderId']] ?? null);
        static::assertArrayNotHasKey($old['orderId'], $sources);
        $connection = $this->service(ConnectionResolver::class)->get($this->connectionId, Context::createCLIContext());
        static::assertNotNull($connection);
        $skip = $this->service(PayloadFactory::class)->build(SyncEntity::Order, RemoteType::EcomOrder, [$old['orderId']], $connection, Context::createCLIContext())[$old['orderId']] ?? null;
        static::assertInstanceOf(SkipReason::class, $skip);
        static::assertSame('before_import_window', $skip->code);

        // all historical orders: window 0
        $this->setConnectionColumn('ecom_import_months', 0);
        $this->processor()->process(SyncEntity::Order, [$old['orderId']]);
        $this->runQueue();
        static::assertSame(0, $this->bodyOf('POST ecomOrders')['source']);
    }

    public function testEcomCustomerIsCreatedOnceUnderItsLock(): void
    {
        $customerId = $this->newCustomerId();
        $this->drainCoreQueue();
        $customerMessages = $this->syncMessages(QueueName::LIVE, SyncEcomCustomerMessage::class);
        static::assertCount(1, $customerMessages);

        // another worker holds the customer: its own message is deferred, nothing is sent
        $lock = $this->service(RecordLock::class)->acquire($this->key(SyncEntity::Customer, $customerId, $this->connectionId, RemoteType::EcomCustomer));
        static::assertNotNull($lock);
        $this->runQueue(1, false);
        static::assertSame([], $this->calls());
        $lock->release();

        // the order resolves the customer (find by external id, create); the deferred customer message then sends nothing
        $this->placeOrder([$this->newCatalogProduct('ac-lock-' . substr(Uuid::randomHex(), 0, 6))], [], $customerId);
        $this->runQueue();
        static::assertCount(1, array_filter($this->calls(), static fn (string $call): bool => $call === 'POST ecomCustomers'));
        static::assertCount(1, $this->activeCampaign->ecomCustomers);

        // a second Shopware customer with the same address (guest checkout) shares the remote customer
        $email = self::text($this->db()->fetchOne('SELECT `email` FROM `customer` WHERE `id` = ?', [Uuid::fromHexToBytes($customerId)]));
        $guestId = $this->newCustomerId();
        $this->repo('customer')->update([['id' => $guestId, 'email' => $email, 'guest' => true]], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame(
            $this->state(SyncEntity::Customer, $customerId, RemoteType::EcomCustomer)?->remoteId,
            $this->state(SyncEntity::Customer, $guestId, RemoteType::EcomCustomer)?->remoteId,
            '422 on the address: adopted',
        );

        // deletes: the shared customer stays until its last record is gone
        $this->repo('customer')->delete([['id' => $guestId]], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame([], $this->calls());
    }

    public function testDeletedOrderAndCustomerAreDeletedInActiveCampaign(): void
    {
        $order = $this->placeOrder([$this->newCatalogProduct('ac-del-' . substr(Uuid::randomHex(), 0, 6))]);
        $this->runQueue();
        $orderRemoteId = $this->state(SyncEntity::Order, $order['orderId'], RemoteType::EcomOrder)?->remoteId;
        $customerRemoteId = $this->state(SyncEntity::Customer, $order['customerId'], RemoteType::EcomCustomer)?->remoteId;

        $this->repo('order')->delete([['id' => $order['orderId']]], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame(['DELETE ecomOrders/' . $orderRemoteId], $this->calls());

        $this->repo('customer')->delete([['id' => $order['customerId']]], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame(['DELETE ecomCustomers/' . $customerRemoteId], $this->calls());
        static::assertSame([], $this->activeCampaign->ecomCustomers);
    }

    private static function text(mixed $value): string
    {
        static::assertIsString($value);

        return $value;
    }

    private function stateMachine(): StateMachineRegistry
    {
        return $this->service(StateMachineRegistry::class);
    }

    private function domainUrl(): string
    {
        $url = $this->db()->fetchOne(
            'SELECT `url` FROM `sales_channel_domain` WHERE `sales_channel_id` = ? AND `language_id` = ? ORDER BY `currency_id` = ? DESC, `created_at`, `url` LIMIT 1',
            [Uuid::fromHexToBytes(TestDefaults::SALES_CHANNEL), Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM), Uuid::fromHexToBytes(Defaults::CURRENCY)],
        );
        static::assertIsString($url, 'the test sales channel has a domain');

        return rtrim($url, '/');
    }

    private function newCurrency(string $iso, float $factor): string
    {
        $id = $this->db()->fetchOne('SELECT LOWER(HEX(`id`)) FROM `currency` WHERE `iso_code` = ?', [$iso]);
        if (\is_string($id)) {
            return $id;
        }
        $id = Uuid::randomHex();
        $this->repo('currency')->create([[
            'id' => $id,
            'isoCode' => $iso,
            'factor' => $factor,
            'symbol' => $iso,
            'shortName' => $iso,
            'name' => $iso,
            'itemRounding' => ['decimals' => 2, 'interval' => 0.01, 'roundForNet' => true],
            'totalRounding' => ['decimals' => 2, 'interval' => 0.01, 'roundForNet' => true],
        ]], Context::createDefaultContext());

        return $id;
    }
}
