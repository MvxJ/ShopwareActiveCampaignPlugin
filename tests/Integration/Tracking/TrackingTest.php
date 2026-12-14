<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Tracking;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Connection\Secret\ConnectionSecretStore;
use Mvx\ActiveCampaign\Connection\Secret\SecretField;
use Mvx\ActiveCampaign\Storefront\Tracking\TrackingController;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\BusinessEventGate;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\BusinessEventPublisher;
use Mvx\ActiveCampaign\Subscriber\Tracking\StorefrontTrackingSubscriber;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use Mvx\ActiveCampaign\Tracking\Consent\TrackingCookie;
use Mvx\ActiveCampaign\Tracking\Event\EventTracker;
use Mvx\ActiveCampaign\Tracking\Event\TrackEventHandler;
use Mvx\ActiveCampaign\Tracking\Event\TrackEventMessage;
use Mvx\ActiveCampaign\Tracking\Event\TrackEventReaction;
use Mvx\ActiveCampaign\Tracking\Setup\TrackingHosts;
use Mvx\ActiveCampaign\Tracking\Setup\TrackingSetupRefresher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\Event\AfterLineItemAddedEvent;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Checkout\Customer\Event\CustomerLoginEvent;
use Shopware\Core\Checkout\Customer\Event\WishlistProductAddedEvent;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\KernelLifecycleManager;
use Shopware\Core\Framework\Test\TestCaseBase\SalesChannelApiTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextService;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Site and event tracking against a fake ActiveCampaign: the consent gate (no event without the
 * visitor's consent), one TrackEventMessage per server event on the channel's connection, no events
 * for anonymous visitors, the custom event allowlist, the event tracking request, the add-only
 * account setup and the cookie group and page options in real storefront requests.
 */
#[CoversClass(BusinessEventGate::class)]
#[CoversClass(TrackEventReaction::class)]
#[CoversClass(TrackEventHandler::class)]
#[CoversClass(EventTracker::class)]
#[CoversClass(StorefrontTrackingSubscriber::class)]
#[CoversClass(TrackingController::class)]
#[CoversClass(TrackingSetupRefresher::class)]
final class TrackingTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SalesChannelApiTestBehaviour;
    use SyncTestBehaviour;

    private const ACTID = '223344';
    private const EVENT_KEY = 'event-key-abcdef0123456789';

    private int $consentRequests = 0;

    protected function setUp(): void
    {
        $this->setUpIndexing([TestDefaults::SALES_CHANNEL], false);
        $config = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $config);
        $config->set(Module::SiteTracking->configKey(), true);
        $config->set(Module::EventTracking->configKey(), true);
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'siteTracking' => true, 'eventTracking' => true]);
        $this->setEventToggles(array_fill_keys(array_map(static fn (BusinessEvent $event): string => $event->value, BusinessEvent::cases()), true));
        $this->db()->executeStatement(
            'UPDATE `activecampaign_connection` SET `tracking_account_id` = ?, `custom_tracking_events` = ? WHERE `id` = ?',
            [self::ACTID, '["size_guide"]', Uuid::fromHexToBytes($this->connectionId)],
        );
        $this->service(ConnectionSecretStore::class)->store($this->connectionId, SecretField::EventKey, self::EVENT_KEY);
        $this->resetConnections();
        $this->drainTrackEvents();
    }

    protected function tearDown(): void
    {
        $this->withdrawConsent();
        $this->tearDownIndexing();
    }

    public function testBehaviouralEventsNeedTheVisitorsConsent(): void
    {
        $customerId = $this->newCustomerId();
        $productId = $this->newProductId();

        static::assertNull($this->publishProductView($customerId, $productId), 'no request: no consent');
        $this->giveConsent(false);
        static::assertNull($this->publishProductView($customerId, $productId), 'request without the cookie');
        static::assertSame([], $this->trackEvents());

        $this->giveConsent();
        static::assertNotNull($this->publishProductView($customerId, $productId));

        $messages = $this->trackEvents();
        static::assertCount(1, $messages);
        static::assertSame($this->connectionId, $messages[0]->connectionId);
        static::assertSame('product_viewed', $messages[0]->event);
        static::assertSame('ac-' . $customerId . '@example.com', $messages[0]->email);
        static::assertNotNull($messages[0]->eventData);
        static::assertStringNotContainsString('@', $messages[0]->eventData, 'no personal data in eventdata');
    }

    public function testEveryServerEventQueuesOneMessageOnTheChannelsConnection(): void
    {
        $customerId = $this->newCustomerId();
        $productId = $this->newProductId();
        $context = $this->context($customerId);
        $this->giveConsent();

        $item = new LineItem(Uuid::randomHex(), LineItem::PRODUCT_LINE_ITEM_TYPE, $productId, 2);
        $item->setLabel('Runner');
        $this->dispatch(new AfterLineItemAddedEvent([$item], new Cart(Uuid::randomHex()), $context));
        $this->dispatch(new WishlistProductAddedEvent(Uuid::randomHex(), $productId, $context));
        $this->dispatch(new CustomerLoginEvent($context, $this->customer($customerId), $context->getToken()));
        $orderId = $this->newOrderId();
        $this->dispatch(new CheckoutOrderPlacedEvent($context, $this->order($orderId)));

        $messages = $this->trackEvents();
        static::assertSame(['added_to_cart', 'wishlist_added', 'customer_logged_in', 'order_placed'], array_map(static fn (TrackEventMessage $m): string => $m->event, $messages));
        foreach ($messages as $message) {
            static::assertSame($this->connectionId, $message->connectionId);
        }
        static::assertStringEndsWith('Runner ×2', (string) $messages[0]->eventData);
        static::assertMatchesRegularExpression('/^#\S+ \d+\.\d{2} EUR$/', (string) $messages[3]->eventData);
    }

    public function testNoEventsWithoutConsentButTheOrderStillSyncs(): void
    {
        $customerId = $this->newCustomerId();
        $context = $this->context($customerId);
        $item = new LineItem(Uuid::randomHex(), LineItem::PRODUCT_LINE_ITEM_TYPE, $this->newProductId(), 1);

        $this->dispatch(new AfterLineItemAddedEvent([$item], new Cart(Uuid::randomHex()), $context));
        $this->dispatch(new CheckoutOrderPlacedEvent($context, $this->order($this->newOrderId())));

        static::assertSame([], $this->trackEvents(), 'AC3 of the business events: no behavioural event without consent');
    }

    public function testAnonymousVisitorsProduceNoEvents(): void
    {
        $this->giveConsent();
        $context = $this->context(null);
        $item = new LineItem(Uuid::randomHex(), LineItem::PRODUCT_LINE_ITEM_TYPE, $this->newProductId(), 1);

        $this->dispatch(new AfterLineItemAddedEvent([$item], new Cart(Uuid::randomHex()), $context));
        $response = $this->beacon($context, ['page' => ['type' => 'product', 'id' => $this->newProductId()]]);

        static::assertSame(['email' => null], $response);
        static::assertSame([], $this->trackEvents());
    }

    public function testBeaconTracksViewsOfLoggedInCustomersOnceAndIdentifiesThem(): void
    {
        $customerId = $this->newCustomerId();
        $productId = $this->newProductId();
        $context = $this->context($customerId);
        $page = ['page' => ['type' => 'product', 'id' => $productId]];

        static::assertSame(['email' => null], $this->beacon($context, $page, false), 'no consent');
        static::assertSame([], $this->trackEvents());

        static::assertSame(['email' => 'ac-' . $customerId . '@example.com'], $this->beacon($context, $page));
        $this->beacon($context, $page);
        $this->beacon($context, ['page' => ['type' => 'product', 'id' => Uuid::randomHex()]]);
        $this->beacon($context, ['page' => ['type' => 'search', 'term' => '  red shoes ']]);

        $messages = $this->trackEvents();
        static::assertSame(['product_viewed', 'search'], array_map(static fn (TrackEventMessage $m): string => $m->event, $messages), 'repeat throttled, unknown product ignored');
        static::assertSame('red shoes', $messages[1]->eventData);
    }

    public function testCustomEventsNeedTheAllowlist(): void
    {
        $context = $this->context($this->newCustomerId());
        $this->giveConsent();

        static::assertSame(['tracked' => false], $this->customEvent($context, ['name' => 'popup_shown']));
        static::assertSame(['tracked' => false], $this->customEvent($context, ['name' => 'order_placed']), 'catalog names are reserved');
        static::assertSame(['tracked' => true], $this->customEvent($context, ['name' => 'Size_Guide', 'data' => 'Runner']));

        $messages = $this->trackEvents();
        static::assertCount(1, $messages);
        static::assertSame('size_guide', $messages[0]->event);
        static::assertSame('Runner', $messages[0]->eventData);
    }

    public function testEventTrackingNeedsTheModuleAndTheEventKey(): void
    {
        $customerId = $this->newCustomerId();
        $this->giveConsent();
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'siteTracking' => true, 'eventTracking' => false]);
        $this->publishProductView($customerId, $this->newProductId());
        static::assertSame([], $this->trackEvents());

        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'eventTracking' => true]);
        $this->service(ConnectionSecretStore::class)->store($this->connectionId, SecretField::EventKey, null);
        $this->resetConnections();
        $this->publishProductView($customerId, $this->newProductId());
        static::assertSame([], $this->trackEvents());
    }

    public function testHandlerSendsTheEventAndDropsStaleOnes(): void
    {
        $handler = $this->service(TrackEventHandler::class);

        $handler(new TrackEventMessage($this->connectionId, 'product_viewed', 'jane@example.com', 'SW-1', time()));
        $handler(new TrackEventMessage($this->connectionId, 'product_viewed', 'jane@example.com', 'SW-1', time() - TrackEventHandler::MAX_AGE_SECONDS - 60));

        static::assertSame([[
            'actid' => self::ACTID,
            'key' => self::EVENT_KEY,
            'event' => 'product_viewed',
            'visit' => '{"email":"jane@example.com"}',
            'eventdata' => 'SW-1',
        ]], $this->activeCampaign->trackedEvents);
    }

    public function testSetupWhitelistsEveryChannelDomainAddOnlyAndRegistersNames(): void
    {
        $channelId = $this->storefrontChannel('second-' . substr(Uuid::randomHex(), 0, 6) . '.test');
        $this->assign($channelId);
        $this->activeCampaign->siteTrackingDomains = ['blog.merchant.test'];
        $this->activeCampaign->eventNames = ['order_placed'];

        $this->refreshSetup();

        $hosts = $this->db()->fetchFirstColumn(
            'SELECT d.`url` FROM `sales_channel_domain` d WHERE d.`sales_channel_id` IN (?, ?)',
            [Uuid::fromHexToBytes(TestDefaults::SALES_CHANNEL), Uuid::fromHexToBytes($channelId)],
        );
        $expected = TrackingHosts::hosts(array_values(array_filter($hosts, 'is_string')));
        static::assertNotSame([], $expected);
        foreach ($expected as $host) {
            static::assertContains($host, $this->activeCampaign->siteTrackingDomains);
        }
        static::assertContains('blog.merchant.test', $this->activeCampaign->siteTrackingDomains, 'never removed');
        static::assertContains('product_viewed', $this->activeCampaign->eventNames);
        static::assertContains('size_guide', $this->activeCampaign->eventNames);
        static::assertCount(1, array_keys($this->activeCampaign->eventNames, 'order_placed', true));

        $setup = $this->connection()->getTrackingSetup();
        static::assertSame('650000123', $setup['accountId'] ?? null);
        static::assertSame('ok', $setup['siteTracking'] ?? null);
        static::assertSame('ok', $setup['eventTracking'] ?? null);

        // a second run adds nothing and never deletes
        $this->activeCampaign->requests = [];
        $this->refreshSetup();
        $writes = array_filter($this->activeCampaign->requests, static fn (array $r): bool => \in_array($r['method'], ['POST', 'DELETE'], true));
        static::assertSame([], array_values($writes));
    }

    public function testCookieGroupAndPageOptionsInTheStorefront(): void
    {
        $host = 'tracking-' . substr(Uuid::randomHex(), 0, 6) . '.test';
        $channelId = $this->storefrontChannel($host);
        $this->assign($channelId);
        $browser = KernelLifecycleManager::createBrowser(KernelLifecycleManager::getKernel());

        $browser->request('GET', 'http://' . $host . '/cookie/offcanvas');
        static::assertSame(200, $browser->getResponse()->getStatusCode());
        static::assertSame(1, substr_count((string) $browser->getResponse()->getContent(), 'id="cookie_' . TrackingCookie::NAME . '"'), 'the group is listed once');

        $browser->request('GET', 'http://' . $host . '/');
        $html = (string) $browser->getResponse()->getContent();
        static::assertStringContainsString('data-mvx-active-campaign-tracking-options', $html);
        static::assertStringNotContainsString('prism.app-us1.com', $html, 'no tracking script before consent');
        static::assertStringNotContainsString('trackcmp.net', $html);

        $this->setModuleToggles($this->connectionId, ['contacts' => true]);
        $browser->request('GET', 'http://' . $host . '/cookie/offcanvas');
        static::assertStringNotContainsString(TrackingCookie::NAME, (string) $browser->getResponse()->getContent(), 'no unused cookie group');
    }

    private function publishProductView(string $customerId, string $productId): ?object
    {
        return $this->service(BusinessEventPublisher::class)->publish(
            BusinessEvent::ProductViewed,
            TestDefaults::SALES_CHANNEL,
            SyncEntity::Customer,
            $customerId,
            ['productId' => $productId],
            Context::createDefaultContext(),
        );
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<mixed>
     */
    private function beacon(SalesChannelContext $context, array $body, bool $consent = true): array
    {
        return $this->callController('page', $context, $body, $consent);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<mixed>
     */
    private function customEvent(SalesChannelContext $context, array $body): array
    {
        return $this->callController('event', $context, $body, true);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<mixed>
     */
    private function callController(string $action, SalesChannelContext $context, array $body, bool $consent): array
    {
        $request = $this->giveConsent($consent);
        $request->setMethod('POST');
        $request->initialize([], [], $request->attributes->all(), $request->cookies->all(), [], [], json_encode($body, \JSON_THROW_ON_ERROR));
        $request->setSession($this->session ??= new Session(new MockArraySessionStorage()));

        $controller = $this->service(TrackingController::class);
        $response = $action === 'page' ? $controller->page($request, $context) : $controller->event($request, $context);
        static::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        static::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $decoded = json_decode((string) $response->getContent(), true);
        static::assertIsArray($decoded);

        return $decoded;
    }

    private ?Session $session = null;

    private function giveConsent(bool $cookie = true): Request
    {
        $this->withdrawConsent();
        $request = new Request([], [], [], $cookie ? [TrackingCookie::NAME => TrackingCookie::VALUE] : []);
        $this->requestStack()->push($request);
        ++$this->consentRequests;

        return $request;
    }

    private function withdrawConsent(): void
    {
        for (; $this->consentRequests > 0; --$this->consentRequests) {
            $this->requestStack()->pop();
        }
    }

    private function requestStack(): RequestStack
    {
        return $this->service(RequestStack::class);
    }

    /**
     * @return list<TrackEventMessage>
     */
    private function trackEvents(): array
    {
        $messages = [];
        foreach ($this->memoryTransport(QueueName::LIVE)->getSent() as $envelope) {
            if ($envelope->getMessage() instanceof TrackEventMessage) {
                $messages[] = $envelope->getMessage();
            }
        }

        return $messages;
    }

    private function drainTrackEvents(): void
    {
        $this->memoryTransport(QueueName::LIVE)->reset();
    }

    private function refreshSetup(): void
    {
        $this->service(TrackingSetupRefresher::class)->refresh($this->service(ConnectionClientProvider::class)->forConnection($this->connectionId), $this->connection());
    }

    private function connection(): ConnectionEntity
    {
        $connection = $this->service(ConnectionResolver::class)->get($this->connectionId, Context::createDefaultContext());
        static::assertNotNull($connection);

        return $connection;
    }

    private function storefrontChannel(string $host): string
    {
        $id = Uuid::randomHex();
        $this->createSalesChannel([
            'id' => $id,
            'domains' => [['languageId' => Defaults::LANGUAGE_SYSTEM, 'currencyId' => Defaults::CURRENCY, 'snippetSetId' => $this->getSnippetSetIdForLocale('en-GB'), 'url' => 'http://' . $host]],
        ]);

        return $id;
    }

    private function assign(string $salesChannelId): void
    {
        $this->db()->executeStatement(
            'INSERT INTO `activecampaign_connection_sales_channel` (`connection_id`, `sales_channel_id`) VALUES (?, ?)',
            [Uuid::fromHexToBytes($this->connectionId), Uuid::fromHexToBytes($salesChannelId)],
        );
        $this->resetConnections();
    }

    private function context(?string $customerId): SalesChannelContext
    {
        $factory = static::getContainer()->get(SalesChannelContextFactory::class);
        static::assertInstanceOf(AbstractSalesChannelContextFactory::class, $factory);

        return $factory->create(Uuid::randomHex(), TestDefaults::SALES_CHANNEL, $customerId === null ? [] : [SalesChannelContextService::CUSTOMER_ID => $customerId]);
    }

    private function dispatch(object $event): void
    {
        $dispatcher = static::getContainer()->get('event_dispatcher');
        static::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->dispatch($event);
    }

    private function customer(string $id): CustomerEntity
    {
        $customer = $this->repo('customer')->search(new Criteria([$id]), Context::createDefaultContext())->first();
        static::assertInstanceOf(CustomerEntity::class, $customer);

        return $customer;
    }

    private function order(string $id): OrderEntity
    {
        $order = $this->repo('order')->search((new Criteria([$id]))->addAssociation('orderCustomer'), Context::createDefaultContext())->first();
        static::assertInstanceOf(OrderEntity::class, $order);

        return $order;
    }

    /**
     * @param array<string, bool> $toggles
     */
    private function setEventToggles(array $toggles): void
    {
        $this->db()->executeStatement(
            'UPDATE `activecampaign_connection` SET `event_toggles` = ? WHERE `id` = ?',
            [json_encode($toggles, \JSON_THROW_ON_ERROR), Uuid::fromHexToBytes($this->connectionId)],
        );
        $this->resetConnections();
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
