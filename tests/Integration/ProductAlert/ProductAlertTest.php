<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\ProductAlert;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Secret\ConnectionSecretStore;
use Mvx\ActiveCampaign\Connection\Secret\SecretField;
use Mvx\ActiveCampaign\Privacy\Erasure\AnonymizeRemoteDataHandler;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataExporter;
use Mvx\ActiveCampaign\ProductAlert\Alert\ProductAlertStore;
use Mvx\ActiveCampaign\ProductAlert\Delivery\AlertFanOut;
use Mvx\ActiveCampaign\ProductAlert\Delivery\BulkDeliverAlertMessage;
use Mvx\ActiveCampaign\ProductAlert\Delivery\DeliverAlertHandler;
use Mvx\ActiveCampaign\ProductAlert\Delivery\DeliverAlertMessage;
use Mvx\ActiveCampaign\ProductAlert\Delivery\RegisterAlertHandler;
use Mvx\ActiveCampaign\ProductAlert\Delivery\RegisterAlertMessage;
use Mvx\ActiveCampaign\ProductAlert\Delivery\UnsubscribeSigner;
use Mvx\ActiveCampaign\ProductAlert\Detection\AlertStateChecker;
use Mvx\ActiveCampaign\ProductAlert\Detection\BackInStockSettleHandler;
use Mvx\ActiveCampaign\ProductAlert\Detection\BackInStockSettleMessage;
use Mvx\ActiveCampaign\ProductAlert\Detection\ProductAlertCheckHandler;
use Mvx\ActiveCampaign\ProductAlert\Detection\ProductAlertCheckMessage;
use Mvx\ActiveCampaign\ProductAlert\Privacy\ProductAlertData;
use Mvx\ActiveCampaign\ProductAlert\Privacy\ProductAlertPruner;
use Mvx\ActiveCampaign\ProductAlert\ProductAlertException;
use Mvx\ActiveCampaign\ProductAlert\Settings\AlertSettings;
use Mvx\ActiveCampaign\ProductAlert\Settings\AlertSettingsProvider;
use Mvx\ActiveCampaign\ProductAlert\Subscribe\AlertSignup;
use Mvx\ActiveCampaign\ProductAlert\Subscribe\ProductAlertDoubleOptInEvent;
use Mvx\ActiveCampaign\StoreApi\Route\ProductAlertResponse;
use Mvx\ActiveCampaign\StoreApi\Route\ProductAlertRoute;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use Mvx\ActiveCampaign\Tracking\Event\TrackEventHandler;
use Mvx\ActiveCampaign\Tracking\Event\TrackEventMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Test\Product\ProductBuilder;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextService;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\Stub\Framework\IdsCollection;
use Shopware\Core\Test\TestDefaults;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * Product alerts against the fake ActiveCampaign, mapped to the acceptance criteria:
 *
 *  - AC1: a guest subscribes (double opt-in), the stock comes back, the contact gets the fields and
 *    then the event back_in_stock (also through the Store API);
 *  - AC2: a price cut of at least the threshold notifies wishlists of customers with marketing
 *    consent; smaller cuts add up against the reference;
 *  - AC3: stock flipping between 0 and 1 gives one event (settle time, one-shot alerts, cooldown);
 *  - AC4: without the marketing checkbox an alert is only a notification (notification list only).
 *
 * Plus the per-contact gap, the bulk lane of large fan-outs, expiry, erasure and export.
 */
#[CoversClass(AlertSignup::class)]
#[CoversClass(AlertStateChecker::class)]
#[CoversClass(AlertFanOut::class)]
#[CoversClass(DeliverAlertHandler::class)]
#[CoversClass(BackInStockSettleHandler::class)]
#[CoversClass(ProductAlertRoute::class)]
#[CoversClass(ProductAlertStore::class)]
#[CoversClass(ProductAlertData::class)]
#[CoversClass(ProductAlertPruner::class)]
final class ProductAlertTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    private const LIST_ID = 42;

    /** @var array<string, int> handled envelopes per transport */
    private array $handled = [];

    /** @var list<BackInStockSettleMessage> */
    private array $settles = [];

    private ?string $confirmUrl = null;

    private ?\Closure $listener = null;

    protected function setUp(): void
    {
        $this->setUpIndexing([TestDefaults::SALES_CHANNEL], false);
        $config = $this->service(SystemConfigService::class);
        $config->set(Module::ProductAlerts->configKey(), true);
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'productAlerts' => true]);
        $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `tracking_account_id` = ? WHERE `id` = ?', ['650000123', Uuid::fromHexToBytes($this->connectionId)]);
        $this->service(ConnectionSecretStore::class)->store($this->connectionId, SecretField::EventKey, 'event-key-0000000000000000000000');
        $this->resetConnections();
        $this->settings(['listId' => self::LIST_ID, 'contactGapMinutes' => 0]);

        $this->listener = function (ProductAlertDoubleOptInEvent $event): void {
            $this->confirmUrl = $event->getUrl();
        };
        $this->service(EventDispatcherInterface::class)->addListener(ProductAlertDoubleOptInEvent::EVENT_NAME, $this->listener);
        $this->handled = [];
        $this->settles = [];
        foreach ([QueueName::LIVE, QueueName::BULK] as $name) {
            $this->memoryTransport($name)->reset();
        }
    }

    protected function tearDown(): void
    {
        if ($this->listener !== null) {
            $this->service(EventDispatcherInterface::class)->removeListener(ProductAlertDoubleOptInEvent::EVENT_NAME, $this->listener);
        }
        $this->tearDownIndexing();
    }

    public function testGuestConfirmsAndGetsTheFieldsBeforeTheBackInStockEvent(): void
    {
        $productId = $this->product(0, 100.0);
        $response = $this->subscribe(['productId' => $productId, 'type' => 'back_in_stock', 'email' => 'Guest@Example.com']);
        static::assertSame('pending_confirmation', $response->getStatus());
        static::assertNotNull($this->confirmUrl, 'the double opt-in mail is sent');
        $this->drain();
        static::assertSame([], $this->activeCampaign->requests, 'nothing reaches ActiveCampaign before the confirmation');

        static::assertMatchesRegularExpression('#/mvx-active-campaign/product-alert/confirm/([0-9a-f]{32})/([A-Za-z0-9_-]+)$#', (string) $this->confirmUrl);
        preg_match('#/confirm/([0-9a-f]{32})/([A-Za-z0-9_-]+)$#', (string) $this->confirmUrl, $match);
        [$confirmId, $token] = [$match[1] ?? '', $match[2] ?? ''];
        static::assertSame('confirmed', $this->route()->confirm(new RequestDataBag(['id' => $confirmId, 'token' => $token]), $this->context())->getStatus());
        static::assertSame('confirmed', $this->route()->confirm(new RequestDataBag(['id' => $confirmId, 'token' => $token]), $this->context())->getStatus(), 'a second click is fine');
        $this->drain();

        $contactId = $this->contactId('guest@example.com');
        static::assertContains('contactLists', $this->paths());
        static::assertContains('sw-alert-back-in-stock', $this->activeCampaign->tagNamesOf($contactId));
        static::assertNotNull($this->stateRow($productId), 'the subscription sets the baseline');

        $this->activeCampaign->requests = [];
        $this->setStock($productId, 5);
        $this->drain();
        static::assertCount(1, $this->settles, 'the event waits for the settle time');
        static::assertCount(0, $this->activeCampaign->trackedEvents);
        $this->runSettles();
        $this->drain();

        static::assertSame('notified', $this->alertRow($confirmId)['status']);
        $events = $this->activeCampaign->trackedEvents;
        static::assertCount(1, $events);
        static::assertSame(['back_in_stock', 'guest@example.com'], [$events[0]['event'] ?? null, self::visitEmail($events[0])]);

        $sequence = array_values(array_filter(array_map(
            static fn (array $request): ?string => $request['host'] === 'trackcmp.net' ? 'event' : ($request['path'] === 'contact/sync' ? 'sync' : null),
            $this->activeCampaign->requests,
        )));
        static::assertSame(['sync', 'event'], $sequence, 'contact and fields before the event');

        $fields = $this->activeCampaign->fieldValues[$contactId] ?? [];
        $byTag = [];
        foreach ($this->activeCampaign->fields as $id => $field) {
            $byTag[$field['perstag']] = $fields[$id] ?? null;
        }
        static::assertSame('back_in_stock', $byTag['SW_ALERT_TYPE'] ?? null);
        static::assertSame('100.00', $byTag['SW_ALERT_PRICE'] ?? null);
        static::assertSame('EUR', $byTag['SW_ALERT_CURRENCY'] ?? null);
        static::assertNotSame('', $byTag['SW_ALERT_PRODUCT_NAME'] ?? '');
        static::assertStringContainsString('/mvx-active-campaign/product-alert/unsubscribe/' . $confirmId . '/', (string) ($byTag['SW_ALERT_UNSUBSCRIBE_URL'] ?? ''));
    }

    public function testLoggedInCustomerSubscribesThroughTheStoreApiWithoutConfirmation(): void
    {
        $productId = $this->product(0, 50.0);
        $customerId = $this->newCustomerId();
        $response = $this->subscribe(['productId' => $productId, 'type' => 'back_in_stock', 'email' => 'ignored@example.com'], $this->context($customerId));
        static::assertSame('active', $response->getStatus());
        static::assertNull($this->confirmUrl);
        $again = $this->subscribe(['productId' => $productId, 'type' => 'back_in_stock'], $this->context($customerId));
        static::assertSame($response->getData()['alert'], $again->getData()['alert'], 'a repeated subscribe keeps the alert');

        $this->setStock($productId, 3);
        $this->drain();
        static::assertCount(1, $this->settles, 'a change right after the subscribe counts (the baseline is written in the request)');

        $list = $this->route()->list($this->context($customerId))->getData()['alerts'] ?? [];
        static::assertIsArray($list);
        static::assertCount(1, $list);
        static::assertSame('ac-' . $customerId . '@example.com', $this->alertRow(self::str(self::arr($list[0])['id'] ?? null))['email']);
    }

    public function testStoreApiValidationHoneypotAndUnsubscribeLink(): void
    {
        $available = $this->product(5, 20.0);
        $this->assertError(ProductAlertException::ALREADY_AVAILABLE, ['productId' => $available, 'type' => 'back_in_stock', 'email' => 'a@example.com']);
        $this->assertError(ProductAlertException::INVALID_EMAIL, ['productId' => $available, 'type' => 'price_drop', 'email' => 'nope']);
        $this->assertError(ProductAlertException::PRODUCT_NOT_FOUND, ['productId' => Uuid::randomHex(), 'type' => 'price_drop', 'email' => 'b@example.com']);
        $this->assertError(ProductAlertException::INVALID_TARGET_PRICE, ['productId' => $available, 'type' => 'price_drop', 'email' => 'c@example.com', 'targetPrice' => 25]);
        $this->settings(['priceDrop' => false, 'listId' => self::LIST_ID]);
        $this->assertError(ProductAlertException::TYPE_DISABLED, ['productId' => $available, 'type' => 'price_drop', 'email' => 'd@example.com']);
        $this->settings(['listId' => self::LIST_ID, 'doubleOptIn' => 'never']);

        static::assertSame('active', $this->subscribe(['productId' => $available, 'type' => 'price_drop', 'email' => 'bot@example.com', 'hp' => 'filled'])->getStatus());
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_product_alert` WHERE `email` = ?', ['bot@example.com']), 'a filled honeypot stores nothing');

        $alertId = self::str(self::arr($this->subscribe(['productId' => $available, 'type' => 'price_drop', 'email' => 'leave@example.com'])->getData()['alert'] ?? null)['id'] ?? null);
        try {
            $this->route()->cancel($alertId, new RequestDataBag(['signature' => 'forged-signature-000']), $this->context());
            static::fail('a wrong signature cancels nothing');
        } catch (ProductAlertException $e) {
            static::assertSame(ProductAlertException::NOT_FOUND, $e->getErrorCode());
        }
        $signature = $this->service(UnsubscribeSigner::class)->sign($alertId);
        static::assertSame('cancelled', $this->route()->cancel($alertId, new RequestDataBag(['signature' => $signature]), $this->context())->getStatus());
        static::assertSame('cancelled', $this->alertRow($alertId)['status']);
    }

    public function testStockFlappingSendsOneEvent(): void
    {
        $this->settings(['listId' => self::LIST_ID, 'doubleOptIn' => 'never', 'contactGapMinutes' => 0]);
        $productId = $this->product(0, 30.0);
        $this->subscribe(['productId' => $productId, 'type' => 'back_in_stock', 'email' => 'flap@example.com']);
        $this->drain();

        foreach ([1, 0, 1] as $stock) {
            $this->setStock($productId, $stock);
            $this->drain();
        }
        static::assertCount(2, $this->settles, 'two rises, each with its own settle message');
        $this->runSettles();
        $this->drain();
        static::assertCount(1, $this->deliveries(), 'only the settle message of the last rise reports');

        foreach ([0, 1] as $stock) {
            $this->setStock($productId, $stock);
            $this->drain();
        }
        $this->runSettles();
        $this->drain();
        static::assertCount(1, $this->deliveries(), 'the alert was used and the cooldown holds');
        static::assertCount(1, array_filter($this->activeCampaign->trackedEvents, static fn (array $event): bool => ($event['event'] ?? null) === 'back_in_stock'));
    }

    public function testPriceDropNotifiesWishlistsWithConsentFromTheThresholdOn(): void
    {
        $this->settings(['listId' => self::LIST_ID, 'wishlistPriceDrop' => true, 'thresholdPercent' => 10, 'contactGapMinutes' => 0]);
        $productId = $this->product(10, 100.0);
        $fan = $this->newCustomerId();
        $silent = $this->newCustomerId();
        $this->newsletter('ac-' . $fan . '@example.com');
        $this->wishlist($fan, $productId);
        $this->wishlist($silent, $productId);
        $this->drain();
        static::assertNotNull($this->stateRow($productId), 'a new wishlist entry sets the baseline');

        $this->setPrice($productId, 95.0);
        $this->drain();
        static::assertCount(0, $this->deliveries(), '5 % is below the threshold');

        $this->setPrice($productId, 90.0);
        $this->drain();
        $deliveries = $this->deliveries();
        static::assertCount(1, $deliveries, 'two cuts reach exactly 10 %; only the customer with marketing consent');
        static::assertSame(['ac-' . $fan . '@example.com', 'price_drop', 90.0, 100.0], [$deliveries[0]->email, $deliveries[0]->type, $deliveries[0]->price, $deliveries[0]->oldPrice]);
        static::assertSame('price_drop', $this->activeCampaign->trackedEvents[0]['event'] ?? null);

        $this->setPrice($productId, 85.0);
        $this->drain();
        static::assertCount(1, $this->deliveries(), 'the reference moved to the reported price');
    }

    public function testSubscribedPriceDropUsesThePriceAtSubscription(): void
    {
        $this->settings(['listId' => self::LIST_ID, 'doubleOptIn' => 'never', 'contactGapMinutes' => 0]);
        $productId = $this->product(10, 200.0);
        $this->subscribe(['productId' => $productId, 'type' => 'price_drop', 'email' => 'deal@example.com']);
        $this->subscribe(['productId' => $productId, 'type' => 'price_drop', 'email' => 'target@example.com', 'targetPrice' => 150]);
        $this->drain();

        $this->setPrice($productId, 182.0);
        $this->drain();
        static::assertCount(0, $this->deliveries());
        $this->setPrice($productId, 180.0);
        $this->drain();
        static::assertSame(['deal@example.com'], array_map(static fn (DeliverAlertMessage $message): string => $message->email, $this->deliveries()));
        $this->setPrice($productId, 150.0);
        $this->drain();
        static::assertSame(['deal@example.com', 'target@example.com'], array_map(static fn (DeliverAlertMessage $message): string => $message->email, $this->deliveries()));
    }

    public function testWithoutMarketingConsentTheAlertIsOnlyANotification(): void
    {
        $productId = $this->product(0, 10.0);
        $this->settings(['listId' => self::LIST_ID, 'doubleOptIn' => 'never', 'consentMode' => 'transactional']);
        $this->subscribe(['productId' => $productId, 'type' => 'back_in_stock', 'email' => 'plain@example.com', 'marketingConsent' => true]);
        $this->drain();
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `newsletter_recipient` WHERE `email` = ?', ['plain@example.com']), 'the checkbox is ignored in transactional mode');
        $lists = array_values(array_filter($this->activeCampaign->requests, static fn (array $request): bool => $request['path'] === 'contactLists'));
        static::assertCount(1, $lists);
        static::assertEquals(self::LIST_ID, self::arr(self::arr(json_decode((string) $lists[0]['body'], true))['contactList'] ?? null)['list'] ?? null, 'only the notification list');

        $this->settings(['listId' => self::LIST_ID, 'doubleOptIn' => 'never', 'consentMode' => 'marketing_required']);
        $this->assertError(ProductAlertException::CONSENT_REQUIRED, ['productId' => $productId, 'type' => 'back_in_stock', 'email' => 'req@example.com']);

        $this->settings(['listId' => self::LIST_ID, 'doubleOptIn' => 'never', 'consentMode' => 'marketing_optional']);
        $this->subscribe(['productId' => $productId, 'type' => 'back_in_stock', 'email' => 'optional@example.com']);
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `newsletter_recipient` WHERE `email` = ?', ['optional@example.com']), 'unticked: notification only');
        $this->subscribe(['productId' => $productId, 'type' => 'back_in_stock', 'email' => 'fan@example.com', 'marketingConsent' => true]);
        static::assertSame(1, $this->countRows('SELECT COUNT(*) FROM `newsletter_recipient` WHERE `email` = ?', ['fan@example.com']), 'ticked: newsletter with its own double opt-in');
    }

    public function testSecondAlertOfAContactWaitsForTheGap(): void
    {
        $this->settings(['listId' => self::LIST_ID, 'contactGapMinutes' => 30]);
        $handler = $this->service(DeliverAlertHandler::class);
        $productId = $this->product(10, 10.0);
        $email = 'gap-' . Uuid::randomHex() . '@example.com';
        $message = new DeliverAlertMessage($this->connectionId, 'price_drop', $productId, TestDefaults::SALES_CHANNEL, Defaults::LANGUAGE_SYSTEM, Defaults::CURRENCY, $email, null, 9.0, 10.0);

        $handler($message);
        $handler($message);
        $sent = $this->memoryTransport(QueueName::LIVE)->getSent();
        $deferred = array_values(array_filter($sent, static fn ($envelope): bool => $envelope->getMessage() instanceof DeliverAlertMessage));
        static::assertCount(1, $deferred, 'the second alert is queued again');
        $delay = $deferred[0]->last(DelayStamp::class);
        static::assertInstanceOf(DelayStamp::class, $delay);
        static::assertGreaterThan(29 * 60 * 1000, $delay->getDelay());
        static::assertCount(1, array_filter($sent, static fn ($envelope): bool => $envelope->getMessage() instanceof TrackEventMessage));
    }

    public function testLargeFanOutGoesToTheBulkLane(): void
    {
        $this->settings(['listId' => self::LIST_ID, 'doubleOptIn' => 'never']);
        $productId = $this->product(0, 10.0);
        $store = $this->service(ProductAlertStore::class);
        for ($i = 0; $i < AlertFanOut::BULK_THRESHOLD + 1; ++$i) {
            $this->db()->executeStatement(
                'INSERT INTO `activecampaign_product_alert` (`id`, `connection_id`, `sales_channel_id`, `product_id`, `product_version_id`, `type`, `email`, `email_hash`, `language_id`, `currency_id`, `status`, `source`, `created_at`, `expires_at`)
                 VALUES (?, ?, ?, ?, ?, \'back_in_stock\', ?, ?, ?, ?, \'active\', \'store_api\', NOW(3), NOW(3) + INTERVAL 1 DAY)',
                [Uuid::randomBytes(), Uuid::fromHexToBytes($this->connectionId), Uuid::fromHexToBytes(TestDefaults::SALES_CHANNEL), Uuid::fromHexToBytes($productId), Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                    'bulk' . $i . '@example.com', hash('sha256', 'bulk' . $i), Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM), Uuid::fromHexToBytes(Defaults::CURRENCY)],
            );
        }
        static::assertSame(51, $this->service(AlertFanOut::class)->backInStock($this->connectionId, $productId, TestDefaults::SALES_CHANNEL, Defaults::CURRENCY, 10.0));
        $bulk = array_filter($this->memoryTransport(QueueName::BULK)->getSent(), static fn ($envelope): bool => $envelope->getMessage() instanceof BulkDeliverAlertMessage);
        static::assertCount(51, $bulk);
        static::assertSame([], $store->active(\Mvx\ActiveCampaign\ProductAlert\Alert\AlertType::BackInStock, $productId, TestDefaults::SALES_CHANNEL), 'every alert is used once');
        static::assertSame(0, $this->service(AlertFanOut::class)->backInStock($this->connectionId, $productId, TestDefaults::SALES_CHANNEL, Defaults::CURRENCY, 10.0));
    }

    public function testExpiryErasureAndExport(): void
    {
        $this->settings(['listId' => self::LIST_ID, 'doubleOptIn' => 'never']);
        $productId = $this->product(0, 10.0);
        $alertId = self::str(self::arr($this->subscribe(['productId' => $productId, 'type' => 'back_in_stock', 'email' => 'erase@example.com'])->getData()['alert'] ?? null)['id'] ?? null);

        $pruner = $this->service(ProductAlertPruner::class);
        $pruner->prune(new \DateTimeImmutable('+89 days'));
        static::assertSame('active', $this->alertRow($alertId)['status']);
        $pruner->prune(new \DateTimeImmutable('+91 days'));
        static::assertSame('expired', $this->alertRow($alertId)['status'], 'alerts expire after the lifetime (90 days)');

        $subject = new ErasureSubject(['erase@example.com']);
        $export = self::arr(self::arr(self::arr($this->service(SubjectDataExporter::class)->export($subject, false))['local'] ?? null)['productAlerts'] ?? null);
        static::assertSame(['back_in_stock', 'expired', 'erase@example.com'], [self::arr($export[0] ?? null)['type'] ?? null, self::arr($export[0] ?? null)['status'] ?? null, self::arr($export[0] ?? null)['email'] ?? null]);

        static::assertSame(1, $this->service(ProductAlertData::class)->erase($subject, new \DateTimeImmutable()));
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_product_alert` WHERE `id` = ?', [Uuid::fromHexToBytes($alertId)]));

        $this->activeCampaign->fields[777] = ['title' => 'Alert: type', 'type' => 'text', 'perstag' => 'SW_ALERT_TYPE', 'options' => [], 'lists' => [0]];
        $this->service(\Mvx\ActiveCampaign\Mapping\Field\Remote\FieldMetadataRefresher::class)->refreshConnection($this->connectionId);
        static::assertContains(777, $this->service(AnonymizeRemoteDataHandler::class)->fieldIds($this->connectionId), 'anonymisation blanks the alert fields');
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function settings(array $settings): void
    {
        ['settings' => $parsed, 'errors' => $errors] = AlertSettings::fromArray($settings);
        static::assertSame([], $errors);
        $this->service(AlertSettingsProvider::class)->save($this->connectionId, $parsed);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function subscribe(array $body, ?SalesChannelContext $context = null): ProductAlertResponse
    {
        $request = new Request(server: ['REMOTE_ADDR' => '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254)]);

        return $this->route()->subscribe(new RequestDataBag($body), $context ?? $this->context(), $request);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function assertError(string $code, array $body): void
    {
        try {
            $this->subscribe($body);
            static::fail('Expected ' . $code);
        } catch (ProductAlertException $e) {
            static::assertSame($code, $e->getErrorCode());
        }
    }

    private function route(): ProductAlertRoute
    {
        return $this->service(ProductAlertRoute::class);
    }

    private function context(?string $customerId = null): SalesChannelContext
    {
        $factory = static::getContainer()->get(SalesChannelContextFactory::class);
        static::assertInstanceOf(AbstractSalesChannelContextFactory::class, $factory);

        return $factory->create(Uuid::randomHex(), TestDefaults::SALES_CHANNEL, $customerId === null ? [] : [SalesChannelContextService::CUSTOMER_ID => $customerId]);
    }

    private function product(int $stock, float $price): string
    {
        $ids = new IdsCollection();
        $number = 'alert-' . Uuid::randomHex();
        /** @var array<string, mixed> $product */
        $product = (new ProductBuilder($ids, $number))->name('Alert shirt')->price($price)->stock($stock)->closeout(true)->visibility(TestDefaults::SALES_CHANNEL)->build();
        $this->repo('product')->create([$product], Context::createDefaultContext());
        $this->drain();

        return $ids->get($number);
    }

    private function setStock(string $productId, int $stock): void
    {
        $this->repo('product')->update([['id' => $productId, 'stock' => $stock]], Context::createDefaultContext());
    }

    private function setPrice(string $productId, float $gross): void
    {
        $this->repo('product')->update([['id' => $productId, 'price' => [['currencyId' => Defaults::CURRENCY, 'gross' => $gross, 'net' => round($gross / 1.19, 2), 'linked' => false]]]], Context::createDefaultContext());
    }

    private function wishlist(string $customerId, string $productId): void
    {
        $this->repo('customer_wishlist')->create([[
            'id' => Uuid::randomHex(),
            'customerId' => $customerId,
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'products' => [['productId' => $productId, 'productVersionId' => Defaults::LIVE_VERSION]],
        ]], Context::createDefaultContext());
    }

    private function newsletter(string $email): void
    {
        $this->repo('newsletter_recipient')->create([[
            'id' => Uuid::randomHex(),
            'email' => $email,
            'status' => 'direct',
            'hash' => Uuid::randomHex(),
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'languageId' => Defaults::LANGUAGE_SYSTEM,
        ]], Context::createDefaultContext());
    }

    /**
     * Handles the queued plugin messages of the product alerts (live and bulk) until both queues are
     * empty; settle messages are kept for runSettles() (in production they wait the settle time).
     */
    private function drain(): void
    {
        for ($i = 0; $i < 500; ++$i) {
            $progress = false;
            foreach ([QueueName::LIVE, QueueName::BULK] as $name) {
                $sent = array_values([...$this->memoryTransport($name)->getSent()]);
                $envelope = $sent[$this->handled[$name] ?? 0] ?? null;
                if ($envelope === null) {
                    continue;
                }
                $progress = true;
                $this->handled[$name] = ($this->handled[$name] ?? 0) + 1;
                $message = $envelope->getMessage();
                match (true) {
                    $message instanceof ProductAlertCheckMessage => $this->service(ProductAlertCheckHandler::class)($message),
                    $message instanceof BackInStockSettleMessage => $this->settles[] = $message,
                    $message instanceof DeliverAlertMessage => $this->service(DeliverAlertHandler::class)($message),
                    $message instanceof RegisterAlertMessage => $this->service(RegisterAlertHandler::class)($message),
                    $message instanceof TrackEventMessage => $this->service(TrackEventHandler::class)($message),
                    default => null,
                };
            }
            if (!$progress) {
                return;
            }
        }
        static::fail('The queue did not drain.');
    }

    private function runSettles(): void
    {
        $settles = $this->settles;
        $this->settles = [];
        foreach ($settles as $message) {
            $this->service(BackInStockSettleHandler::class)($message);
        }
    }

    /**
     * @return list<DeliverAlertMessage>
     */
    private function deliveries(): array
    {
        $messages = [];
        foreach ([QueueName::LIVE, QueueName::BULK] as $name) {
            foreach ($this->memoryTransport($name)->getSent() as $envelope) {
                if ($envelope->getMessage() instanceof DeliverAlertMessage) {
                    $messages[] = $envelope->getMessage();
                }
            }
        }

        return $messages;
    }

    /**
     * @return list<string>
     */
    private function paths(): array
    {
        return array_map(static fn (array $request): string => $request['path'], $this->activeCampaign->requests);
    }

    private function contactId(string $email): int
    {
        $id = array_search($email, $this->activeCampaign->contacts, true);
        static::assertIsInt($id, 'the contact exists in ActiveCampaign');

        return $id;
    }

    /**
     * @return array<string, mixed>
     */
    private function alertRow(string $id): array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM `activecampaign_product_alert` WHERE `id` = ?', [Uuid::fromHexToBytes($id)]);
        static::assertIsArray($row);

        return $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function stateRow(string $productId): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM `activecampaign_product_alert_state` WHERE `product_id` = ?', [Uuid::fromHexToBytes($productId)]);

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, string> $event
     */
    private static function visitEmail(array $event): ?string
    {
        $visit = json_decode($event['visit'] ?? '', true);

        return \is_array($visit) && \is_string($visit['email'] ?? null) ? $visit['email'] : null;
    }

    private static function str(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }

    /**
     * @return array<mixed>
     */
    private static function arr(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = static::getContainer()->get($class);
        static::assertInstanceOf($class, $service);

        return $service;
    }
}
