<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Contact;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Secret\ConnectionSecretStore;
use Mvx\ActiveCampaign\Connection\Secret\SecretField;
use Mvx\ActiveCampaign\Contact\Delete\DeleteContactHandler;
use Mvx\ActiveCampaign\Contact\Delete\DeleteContactMessage;
use Mvx\ActiveCampaign\Contact\Preference\PreferenceReader;
use Mvx\ActiveCampaign\Contact\Preference\PreferenceUpdater;
use Mvx\ActiveCampaign\Contact\Preference\SignupConsentRecorder;
use Mvx\ActiveCampaign\Contact\Settings\ContactSettingsProvider;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingResolver;
use Mvx\ActiveCampaign\StoreApi\Route\CustomerPreferencesRoute;
use Mvx\ActiveCampaign\StoreApi\Route\TrackingRoute;
use Mvx\ActiveCampaign\Storefront\Account\PreferencesController;
use Mvx\ActiveCampaign\Sync\Engine\SyncRecordsHandler;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\TestPayloadBuilder;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use Mvx\ActiveCampaign\Tracking\Event\TrackEventMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\KernelLifecycleManager;
use Shopware\Core\Framework\Test\TestCaseBase\SalesChannelApiTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextPersister;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextService;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Customer preferences against a fake ActiveCampaign, with real Store API and storefront requests:
 * login required, no ActiveCampaign call on render, list-level unsubscribe, subscribe through the
 * newsletter double opt-in, unsubscribe from all, the consent checkbox at registration and checkout
 * (logged in and guest), the tracking routes, the account page and the OpenAPI document.
 */
#[CoversClass(CustomerPreferencesRoute::class)]
#[CoversClass(PreferenceReader::class)]
#[CoversClass(PreferenceUpdater::class)]
#[CoversClass(SignupConsentRecorder::class)]
#[CoversClass(TrackingRoute::class)]
#[CoversClass(PreferencesController::class)]
final class PreferencesTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SalesChannelApiTestBehaviour;
    use SyncTestBehaviour;

    private const PASSWORD = 'shopware-password';

    private string $channelId;

    private string $host;

    private KernelBrowser $browser;

    /** @var array<string, int> handled envelopes per transport */
    private array $handled = [];

    protected function setUp(): void
    {
        $this->channelId = Uuid::randomHex();
        $this->host = 'prefs-' . substr($this->channelId, 0, 8) . '.test';
        $this->browser = $this->createCustomSalesChannelBrowser([
            'id' => $this->channelId,
            'domains' => [['languageId' => Defaults::LANGUAGE_SYSTEM, 'currencyId' => Defaults::CURRENCY, 'snippetSetId' => $this->getSnippetSetIdForLocale('en-GB'), 'url' => 'http://' . $this->host]],
        ]);
        $this->setUpIndexing([$this->channelId], false);
        TestPayloadBuilder::reset(false);
        $this->handled = [];
        $this->config()->set('core.newsletter.doubleOptIn', false);
        $this->config()->set('core.newsletter.doubleOptInRegistered', false);
        $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `default_list_id` = \'7\' WHERE `id` = ?', [Uuid::fromHexToBytes($this->connectionId)]);
        $this->addListMapping('11', 'customer', ['requiresConsent' => true, 'customerManageable' => true, 'offerAtSignup' => true, 'position' => 1, 'listName' => 'Offers']);
        $this->addListMapping('12', 'customer', ['requiresConsent' => false, 'customerManageable' => true, 'position' => 2, 'labels' => [Defaults::LANGUAGE_SYSTEM => ['label' => 'Tips', 'description' => 'Weekly tips']]]);
        $this->addListMapping('13', 'newsletter', ['customerManageable' => true, 'offerAtSignup' => true, 'position' => 3, 'listName' => 'News']);
        $this->resetConnections();
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testRoutesNeedALoggedInCustomerWithoutGuestAccount(): void
    {
        $this->browser->jsonRequest('GET', '/store-api/mvx-active-campaign/preferences');
        static::assertSame(403, $this->browser->getResponse()->getStatusCode());

        $guestId = $this->newCustomer(guest: true);
        $token = Uuid::randomHex();
        $this->service(SalesChannelContextPersister::class)->save($token, ['customerId' => $guestId], $this->channelId, $guestId);
        $this->browser->setServerParameter('HTTP_SW_CONTEXT_TOKEN', $token);
        $this->browser->jsonRequest('GET', '/store-api/mvx-active-campaign/preferences');
        static::assertSame(403, $this->browser->getResponse()->getStatusCode(), 'guest accounts are refused');
        $this->browser->jsonRequest('PATCH', '/store-api/mvx-active-campaign/preferences', ['lists' => [['listId' => '11', 'subscribed' => false]]]);
        static::assertSame(403, $this->browser->getResponse()->getStatusCode());
    }

    public function testReadingShowsManageableListsWithoutCallingActiveCampaign(): void
    {
        $this->loginCustomer('optIn');
        $this->runQueue();

        $this->activeCampaign->requests = [];
        $preferences = $this->request('GET');

        static::assertSame([], $this->activeCampaign->requests, 'no live ActiveCampaign call on render');
        static::assertSame([
            ['listId' => '11', 'label' => 'Offers', 'description' => null, 'status' => 'subscribed', 'syncing' => false],
            ['listId' => '12', 'label' => 'Tips', 'description' => 'Weekly tips', 'status' => 'subscribed', 'syncing' => false],
            ['listId' => '13', 'label' => 'News', 'description' => null, 'status' => 'subscribed', 'syncing' => false],
        ], $preferences['lists'], 'the default list 7 is not manageable and hidden');
        static::assertSame(['status' => 'optIn'], $preferences['newsletter']);
        static::assertStringContainsString('no-store', (string) $this->browser->getResponse()->headers->get('Cache-Control'));
    }

    public function testListLevelUnsubscribeWinsAndOnlyChangesThatList(): void
    {
        $customerId = $this->loginCustomer('optIn');
        $this->runQueue();
        static::assertSame(['11' => 1, '12' => 1, '13' => 1], $this->listCalls(), 'a newsletter mapping replaces the default list');

        $this->request('PATCH', ['lists' => [['listId' => '7', 'subscribed' => false]]]);
        static::assertSame(400, $this->browser->getResponse()->getStatusCode(), 'a list the customer cannot manage');
        $this->request('PATCH', ['lists' => [['listId' => '11']]]);
        static::assertSame(400, $this->browser->getResponse()->getStatusCode(), 'invalid body');

        $preferences = $this->request('PATCH', ['lists' => [['listId' => '11', 'subscribed' => false]]]);
        static::assertSame(200, $this->browser->getResponse()->getStatusCode());
        static::assertFalse($preferences['pending']);
        static::assertSame(['unsubscribed', true], [self::listAt($preferences, 0)['status'], self::listAt($preferences, 0)['syncing']]);

        $this->runQueue();
        static::assertSame(['11' => 2], $this->listCalls(), 'only that list is unsubscribed in ActiveCampaign');
        static::assertSame('optIn', $this->recipientStatusOf($customerId), 'the newsletter consent stays');
        static::assertSame(['store_api', 'Offers'], array_values((array) $this->db()->fetchAssociative('SELECT `source`, `consent_text` FROM `activecampaign_list_preference` WHERE `list_id` = \'11\'')));
        static::assertFalse(self::listAt($this->request('GET'), 0)['syncing']);
    }

    public function testSubscribeWithoutConsentGoesThroughTheDoubleOptIn(): void
    {
        $this->config()->set('core.newsletter.doubleOptInRegistered', true);
        $customerId = $this->loginCustomer(null);
        $this->runQueue();
        static::assertSame(['12' => 1], $this->listCalls(), 'only the list without consent requirement');

        $preferences = $this->request('PATCH', ['lists' => [['listId' => '11', 'subscribed' => true]]]);
        static::assertTrue($preferences['pending']);
        static::assertSame('pending_confirmation', self::listAt($preferences, 0)['status']);
        static::assertSame('notSet', $this->recipientStatusOf($customerId), 'Shopware sent the double opt-in mail');
        $this->runQueue();
        static::assertSame([], $this->listCalls(), 'nothing is subscribed before the confirmation');

        $this->repo('newsletter_recipient')->update([['id' => $this->recipientIdOf($customerId), 'status' => 'optIn', 'confirmedAt' => new \DateTimeImmutable()]], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame(1, $this->listCalls()['11'] ?? null, 'confirmed: the chosen list is active');
    }

    public function testUnsubscribeFromAllOptsOutAndUnsubscribesEveryList(): void
    {
        $customerId = $this->loginCustomer('optIn');
        $this->runQueue();

        $preferences = $this->request('PATCH', ['lists' => [], 'unsubscribeAll' => true]);

        static::assertSame(['unsubscribed', 'unsubscribed', 'unsubscribed'], [self::listAt($preferences, 0)['status'], self::listAt($preferences, 1)['status'], self::listAt($preferences, 2)['status']]);
        static::assertSame('optOut', $this->recipientStatusOf($customerId));
        $this->runQueue();
        static::assertSame(['11' => 2, '12' => 2, '13' => 2], $this->listCalls());
    }

    public function testRegistrationAndCheckoutConsentSubscribeTheChosenList(): void
    {
        // registration through the Store API with a list choice (no double opt-in)
        $email = 'reg-' . substr(Uuid::randomHex(), 0, 8) . '@example.com';
        $this->browser->jsonRequest('POST', '/store-api/account/register', $this->registration($email) + ['mvxActiveCampaign' => ['consent' => true, 'lists' => ['11']]]);
        static::assertSame(200, $this->browser->getResponse()->getStatusCode(), (string) $this->browser->getResponse()->getContent());
        static::assertSame([['11', 'subscribed', 'registration']], $this->preferenceRows($email), 'unticked lists are not stored');
        $customerId = $this->text('SELECT LOWER(HEX(`id`)) FROM `customer` WHERE `email` = ?', [$email]);
        static::assertSame('direct', $this->recipientStatusOf($customerId));
        $this->runQueue();
        static::assertSame(1, $this->listCalls()['11'] ?? null);

        // logged-in checkout: a list the customer had unsubscribed from is subscribed again
        $this->db()->executeStatement('UPDATE `activecampaign_list_preference` SET `status` = \'unsubscribed\' WHERE `email` = ?', [$email]);
        $this->placeOrderWithConsent($customerId, ['consent' => '1', 'lists' => ['11']]);
        static::assertSame([['11', 'subscribed', 'checkout']], $this->preferenceRows($email));

        // guest checkout: the newsletter recipient carries the newsletter list
        $this->browser->jsonRequest('POST', '/store-api/account/register', $this->registration('guest-' . $email, true));
        static::assertSame(200, $this->browser->getResponse()->getStatusCode(), (string) $this->browser->getResponse()->getContent());
        $guestId = $this->text('SELECT LOWER(HEX(`id`)) FROM `customer` WHERE `email` = ?', ['guest-' . $email]);
        $this->runQueue();
        $this->placeOrderWithConsent($guestId, ['consent' => '1']);
        static::assertSame([['13', 'subscribed', 'checkout']], $this->preferenceRows('guest-' . $email), 'guests are offered newsletter lists only');
        $this->runQueue();
        static::assertSame(['13' => 1], $this->listCalls());
    }

    public function testTrackingRoutesUseTheConsentOfTheContextToken(): void
    {
        $this->config()->set(Module::EventTracking->configKey(), true);
        $this->config()->set(Module::SiteTracking->configKey(), true);
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'eventTracking' => true, 'siteTracking' => true]);
        $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `tracking_account_id` = \'223344\', `custom_tracking_events` = \'["size_guide"]\' WHERE `id` = ?', [Uuid::fromHexToBytes($this->connectionId)]);
        $this->service(ConnectionSecretStore::class)->store($this->connectionId, SecretField::EventKey, 'event-key-abcdef0123456789');
        $this->resetConnections();
        $this->loginCustomer(null);

        static::assertSame(['tracked' => false], $this->call('POST', '/store-api/mvx-active-campaign/track-event', ['name' => 'size_guide']), 'no consent');
        static::assertNull($this->call('GET', '/store-api/mvx-active-campaign/tracking/identity')['email']);

        $this->call('POST', '/store-api/mvx-active-campaign/tracking-consent', ['granted' => true]);
        static::assertSame(['tracked' => false], $this->call('POST', '/store-api/mvx-active-campaign/track-event', ['name' => 'not_allowed']));
        static::assertSame(['tracked' => true], $this->call('POST', '/store-api/mvx-active-campaign/track-event', ['name' => 'size_guide', 'data' => 'EU 42']));
        $identity = $this->call('GET', '/store-api/mvx-active-campaign/tracking/identity');
        static::assertSame([true, '223344'], [$identity['siteTracking'], $identity['trackingAccountId']]);
        static::assertIsString($identity['email']);

        $events = array_values(array_filter(
            array_map(static fn ($envelope): object => $envelope->getMessage(), [...$this->memoryTransport(QueueName::LIVE)->getSent()]),
            static fn (object $message): bool => $message instanceof TrackEventMessage,
        ));
        static::assertCount(1, $events);
        static::assertSame(['size_guide', 'EU 42'], [$events[0]->event, $events[0]->eventData]);
    }

    public function testAccountPageMenuEntryAndSave(): void
    {
        $customerId = $this->newCustomer();
        $this->newRecipient($customerId, 'optIn');
        $storefront = KernelLifecycleManager::createBrowser(KernelLifecycleManager::getKernel());
        $storefront->request('POST', 'http://' . $this->host . '/account/login', ['username' => $this->emailOf($customerId), 'password' => self::PASSWORD, 'redirectTo' => 'frontend.account.home.page']);
        static::assertSame(302, $storefront->getResponse()->getStatusCode());

        $storefront->request('GET', 'http://' . $this->host . '/account');
        static::assertStringContainsString('/account/mvx-active-campaign/preferences', (string) $storefront->getResponse()->getContent(), 'menu entry');

        $storefront->request('GET', 'http://' . $this->host . '/account/mvx-active-campaign/preferences');
        $html = (string) $storefront->getResponse()->getContent();
        static::assertSame(200, $storefront->getResponse()->getStatusCode());
        static::assertStringContainsString('Weekly tips', $html);
        static::assertStringContainsString('name="lists[11]"', $html);

        $storefront->request('POST', 'http://' . $this->host . '/account/mvx-active-campaign/preferences', ['lists' => ['12' => '1', '13' => '1']]);
        static::assertSame(302, $storefront->getResponse()->getStatusCode());
        static::assertSame([['11', 'unsubscribed', 'account']], $this->preferenceRows($this->emailOf($customerId)), 'only the changed list is stored');

        $storefront->request('GET', 'http://' . $this->host . '/account/logout');
        $storefront->request('GET', 'http://' . $this->host . '/account/login');
        $html = (string) $storefront->getResponse()->getContent();
        static::assertStringContainsString('name="mvxActiveCampaign[consent]"', $html, 'consent checkbox at registration');
        static::assertStringContainsString('value="11"', $html, 'list choice of the offered lists');
    }

    public function testOpenApiDocumentListsThePluginRoutes(): void
    {
        $this->browser->request('GET', '/store-api/_info/openapi3.json');
        static::assertSame(200, $this->browser->getResponse()->getStatusCode());
        $document = json_decode((string) $this->browser->getResponse()->getContent(), true);
        $paths = \is_array($document) && \is_array($document['paths'] ?? null) ? array_keys($document['paths']) : [];
        foreach (['/mvx-active-campaign/preferences', '/mvx-active-campaign/track-event', '/mvx-active-campaign/tracking/identity', '/mvx-active-campaign/tracking-consent', '/mvx-active-campaign/form/{slotId}', '/mvx-active-campaign/form/confirm', '/mvx-active-campaign/channel-consents'] as $path) {
            static::assertContains($path, $paths);
        }
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function request(string $method, ?array $body = null): array
    {
        return $this->call($method, '/store-api/mvx-active-campaign/preferences', $body);
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, ?array $body = null): array
    {
        $this->browser->jsonRequest($method, $path, $body ?? []);
        $decoded = json_decode((string) $this->browser->getResponse()->getContent(), true);
        static::assertIsArray($decoded);
        unset($decoded['apiAlias']);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private function loginCustomer(?string $newsletterStatus): string
    {
        $customerId = $this->newCustomer();
        if ($newsletterStatus !== null) {
            $this->newRecipient($customerId, $newsletterStatus);
        }
        $this->browser->jsonRequest('POST', '/store-api/account/login', ['email' => $this->emailOf($customerId), 'password' => self::PASSWORD]);
        $token = $this->browser->getResponse()->headers->get(PlatformRequest::HEADER_CONTEXT_TOKEN);
        static::assertIsString($token, (string) $this->browser->getResponse()->getContent());
        $this->browser->setServerParameter('HTTP_SW_CONTEXT_TOKEN', $token);

        return $customerId;
    }

    private function newCustomer(bool $guest = false): string
    {
        $id = Uuid::randomHex();
        $this->repo('customer')->create([[
            'id' => $id,
            'salesChannelId' => $this->channelId,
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
            'customerNumber' => 'PR-' . substr($id, 0, 8),
            'email' => 'pref-' . $id . '@example.com',
            'password' => self::PASSWORD,
            'guest' => $guest,
            'firstName' => 'Max',
            'lastName' => 'Mustermann',
            'salutationId' => $this->getValidSalutationId(),
        ]], Context::createDefaultContext());

        return $id;
    }

    private function newRecipient(string $customerId, string $status): void
    {
        $this->repo('newsletter_recipient')->create([[
            'email' => $this->emailOf($customerId),
            'status' => $status,
            'hash' => Uuid::randomHex(),
            'salesChannelId' => $this->channelId,
            'languageId' => Defaults::LANGUAGE_SYSTEM,
            'confirmedAt' => $status === 'optIn' ? new \DateTimeImmutable() : null,
        ]], Context::createDefaultContext());
    }

    private function emailOf(string $customerId): string
    {
        return $this->text('SELECT `email` FROM `customer` WHERE `id` = ?', [Uuid::fromHexToBytes($customerId)]);
    }

    private function recipientIdOf(string $customerId): string
    {
        return $this->text('SELECT LOWER(HEX(`id`)) FROM `newsletter_recipient` WHERE `email` = ? AND `sales_channel_id` = ?', [$this->emailOf($customerId), Uuid::fromHexToBytes($this->channelId)]);
    }

    private function recipientStatusOf(string $customerId): mixed
    {
        return $this->db()->fetchOne('SELECT `status` FROM `newsletter_recipient` WHERE `email` = ? AND `sales_channel_id` = ?', [$this->emailOf($customerId), Uuid::fromHexToBytes($this->channelId)]);
    }

    /**
     * @return list<list<mixed>> [list id, status, source]
     */
    private function preferenceRows(string $email): array
    {
        return array_map('array_values', $this->db()->fetchAllAssociative(
            'SELECT `list_id`, `status`, `source` FROM `activecampaign_list_preference` WHERE `email` = ? ORDER BY `list_id`',
            [mb_strtolower($email)],
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function registration(string $email, bool $guest = false): array
    {
        return [
            'guest' => $guest,
            'salutationId' => $this->getValidSalutationId(),
            'firstName' => 'Rita',
            'lastName' => 'Register',
            'email' => $email,
            'password' => $guest ? null : self::PASSWORD,
            'acceptedDataProtection' => true,
            'storefrontUrl' => 'http://' . $this->host,
            'billingAddress' => ['countryId' => $this->getValidCountryId(), 'street' => 'Musterstraße 1', 'zipcode' => '12345', 'city' => 'Schöppingen', 'firstName' => 'Rita', 'lastName' => 'Register', 'salutationId' => $this->getValidSalutationId()],
        ];
    }

    /**
     * @param array<string, mixed> $field
     */
    private function placeOrderWithConsent(string $customerId, array $field): void
    {
        $factory = static::getContainer()->get(SalesChannelContextFactory::class);
        static::assertInstanceOf(AbstractSalesChannelContextFactory::class, $factory);
        $context = $factory->create(Uuid::randomHex(), $this->channelId, [SalesChannelContextService::CUSTOMER_ID => $customerId]);
        $order = new OrderEntity();
        $order->setId(Uuid::randomHex());

        $requests = $this->service(RequestStack::class);
        $requests->push(Request::create('/checkout/order', 'POST', [SignupConsentRecorder::FIELD => $field]));
        try {
            $dispatcher = static::getContainer()->get('event_dispatcher');
            static::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
            $dispatcher->dispatch(new CheckoutOrderPlacedEvent($context, $order));
        } finally {
            $requests->pop();
        }
    }

    /**
     * @param array<string, mixed> $preferences
     *
     * @return array<string, mixed>
     */
    private static function listAt(array $preferences, int $index): array
    {
        $lists = $preferences['lists'] ?? null;
        static::assertIsArray($lists);
        $list = $lists[$index] ?? null;
        static::assertIsArray($list);

        /** @var array<string, mixed> $list */
        return $list;
    }

    /**
     * @param list<mixed> $parameters
     */
    private function text(string $sql, array $parameters): string
    {
        $value = $this->db()->fetchOne($sql, $parameters);
        static::assertIsString($value);

        return $value;
    }

    /**
     * @return array<string, int> list statuses sent since the last runQueue(), keyed by list id
     */
    private function listCalls(): array
    {
        $lists = [];
        foreach ($this->activeCampaign->requests as $request) {
            if ($request['method'] . ' ' . $request['path'] !== 'POST contactLists') {
                continue;
            }
            $body = json_decode((string) $request['body'], true);
            $entry = \is_array($body) && \is_array($body['contactList'] ?? null) ? $body['contactList'] : [];
            $list = $entry['list'] ?? null;
            $status = $entry['status'] ?? null;
            static::assertTrue(\is_scalar($list) && is_numeric($status));
            $lists[(string) $list] = (int) $status;
        }

        return $lists;
    }

    /**
     * Handles the plugin's queued record messages until the queues are empty.
     */
    private function runQueue(): void
    {
        $this->drainCoreQueue();
        $this->activeCampaign->requests = [];
        for ($i = 0; $i < 200; ++$i) {
            $envelope = null;
            foreach ([QueueName::LIVE, QueueName::BULK] as $name) {
                $sent = array_values([...$this->memoryTransport($name)->getSent()]);
                $envelope = $sent[$this->handled[$name] ?? 0] ?? null;
                if ($envelope !== null) {
                    $this->handled[$name] = ($this->handled[$name] ?? 0) + 1;

                    break;
                }
            }
            if ($envelope === null) {
                return;
            }
            $message = $envelope->getMessage();
            match (true) {
                $message instanceof AbstractSyncRecordsMessage => $this->service(SyncRecordsHandler::class)($message),
                $message instanceof DeleteContactMessage => $this->service(DeleteContactHandler::class)($message),
                default => null,
            };
            $this->drainCoreQueue();
        }
        static::fail('The queue did not drain.');
    }

    /**
     * @param array<string, mixed> $values
     */
    private function addListMapping(string $listId, string $audience, array $values): void
    {
        $this->repo('activecampaign_list_mapping')->create([[
            'connectionId' => $this->connectionId,
            'audience' => $audience,
            'listId' => $listId,
        ] + $values], Context::createDefaultContext());
        $this->service(ListMappingResolver::class)->reset();
        $this->service(ContactSettingsProvider::class)->reset();
    }

    private function config(): SystemConfigService
    {
        return $this->service(SystemConfigService::class);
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
