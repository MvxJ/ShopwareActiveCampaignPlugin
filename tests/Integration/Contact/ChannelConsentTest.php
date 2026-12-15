<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Contact;

use Mvx\ActiveCampaign\Admin\Controller\ChannelConsentController;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentData;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentFieldProvider;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentPlanner;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentRecorder;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentSettings;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentSettingsProvider;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentStore;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentUpdater;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentValidator;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ConsentChannel;
use Mvx\ActiveCampaign\Contact\Delete\DeleteContactHandler;
use Mvx\ActiveCampaign\Contact\Delete\DeleteContactMessage;
use Mvx\ActiveCampaign\Contact\Preference\SignupConsentRecorder;
use Mvx\ActiveCampaign\Contact\Settings\ContactSettingsProvider;
use Mvx\ActiveCampaign\Form\Queue\SubmitFormHandler;
use Mvx\ActiveCampaign\Form\Queue\SubmitFormMessage;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataExporter;
use Mvx\ActiveCampaign\StoreApi\Route\ChannelConsentRoute;
use Mvx\ActiveCampaign\Sync\Engine\SyncRecordsHandler;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\TestPayloadBuilder;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use Mvx\ActiveCampaign\Webhook\Handler\SubscriptionEventHandler;
use Mvx\ActiveCampaign\Webhook\Handler\UpdateEventHandler;
use Mvx\ActiveCampaign\Webhook\Inbound\ChannelConsentWebhookApplier;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;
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
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextService;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Phone numbers and SMS/WhatsApp consents against the fake ActiveCampaign, mapped to the acceptance
 * criteria:
 *
 *  - AC1: a local number of a Polish address reaches ActiveCampaign in E.164; numbers that cannot be
 *    normalised are not sent;
 *  - AC2: a contact without SMS consent (also with e-mail consent) has no consent flag and no SMS list;
 *  - AC3: a withdrawal in the account (Store API and storefront page) empties the flag, unsubscribes the
 *    SMS list and removes the tag at the next sync.
 *
 * Plus capture at registration, checkout and in CMS forms with proof, ActiveCampaign withdrawals
 * (grants ignored), the phone minimisation switch, erasure and export.
 */
#[CoversClass(ChannelConsentRecorder::class)]
#[CoversClass(ChannelConsentValidator::class)]
#[CoversClass(ChannelConsentUpdater::class)]
#[CoversClass(ChannelConsentStore::class)]
#[CoversClass(ChannelConsentPlanner::class)]
#[CoversClass(ChannelConsentRoute::class)]
#[CoversClass(ChannelConsentWebhookApplier::class)]
#[CoversClass(ChannelConsentData::class)]
#[CoversClass(ChannelConsentController::class)]
final class ChannelConsentTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SalesChannelApiTestBehaviour;
    use SyncTestBehaviour;

    private const PASSWORD = 'shopware-password';
    private const SMS_LIST = 77;

    private string $channelId;

    private string $host;

    private KernelBrowser $browser;

    /** @var array<string, int> handled envelopes per transport */
    private array $handled = [];

    /** @var array<string, int> field id by personalization tag */
    private array $fields = [];

    protected function setUp(): void
    {
        $this->channelId = Uuid::randomHex();
        $this->host = 'sms-' . substr($this->channelId, -12) . '.test';
        $this->browser = $this->createCustomSalesChannelBrowser([
            'id' => $this->channelId,
            'domains' => [['languageId' => Defaults::LANGUAGE_SYSTEM, 'currencyId' => Defaults::CURRENCY, 'snippetSetId' => $this->getSnippetSetIdForLocale('en-GB'), 'url' => 'http://' . $this->host]],
        ]);
        $this->setUpIndexing([$this->channelId], false);
        TestPayloadBuilder::reset(false);
        $this->handled = [];
        $this->service(SystemConfigService::class)->set('core.newsletter.doubleOptIn', false);
        $this->service(SystemConfigService::class)->set('core.newsletter.doubleOptInRegistered', false);
        $this->settings(['enabled' => true, 'channels' => ['sms', 'whatsapp'], 'smsListId' => self::SMS_LIST]);
        $this->fields = $this->service(ChannelConsentFieldProvider::class)->ensure($this->connectionId, [ConsentChannel::Sms, ConsentChannel::WhatsApp]);
        $this->resetConnections();
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testRegistrationWithSmsTickSendsTheE164PhoneFlagListAndTag(): void
    {
        $email = 'reg-' . substr(Uuid::randomHex(), 0, 8) . '@example.com';
        $this->browser->jsonRequest('POST', '/store-api/account/register', $this->registration($email) + [
            'mvxActiveCampaign' => ['channels' => ['sms' => true], 'phone' => '600 123 456'],
        ]);
        static::assertSame(200, $this->browser->getResponse()->getStatusCode(), (string) $this->browser->getResponse()->getContent());

        $row = $this->row($email, 'sms');
        static::assertSame(['granted', '+48600123456', 'registration'], [$row['status'], $row['phone'], $row['source']]);
        static::assertIsString($row['consent_text']);
        static::assertStringContainsString('SMS', $row['consent_text'], 'the shown text is the proof');
        static::assertSame(hash('sha256', $row['consent_text']), $row['text_version']);
        static::assertIsString($row['ip_hash']);
        static::assertNotNull($row['granted_at']);
        static::assertFalse($this->hasRow($email, 'whatsapp'), 'only the ticked channel');
        static::assertSame([], $this->db()->fetchFirstColumn('SELECT `list_id` FROM `activecampaign_list_preference` WHERE `email` = ?', [$email]), 'independent of the e-mail consent');

        $this->runQueue();
        $sync = $this->lastSync($email);
        static::assertSame('+48600123456', $sync['phone'], 'AC1: the local number arrives in E.164');
        static::assertSame('granted', $sync['fields']['SW_SMS_CONSENT'] ?? null);
        static::assertSame(substr($row['granted_at'] ?? '', 0, 10), $sync['fields']['SW_SMS_CONSENT_DATE'] ?? null);
        static::assertArrayNotHasKey('SW_WHATSAPP_CONSENT', $sync['fields']);
        static::assertSame(1, $this->listCalls()[(string) self::SMS_LIST] ?? null, 'the optional SMS list');
        static::assertContains('sw-sms-consent', $this->createdTags());
    }

    public function testRegistrationRefusesATickWithoutUsablePhone(): void
    {
        $email = 'bad-' . substr(Uuid::randomHex(), 0, 8) . '@example.com';
        $this->browser->jsonRequest('POST', '/store-api/account/register', $this->registration($email) + [
            'mvxActiveCampaign' => ['channels' => ['whatsapp' => true], 'phone' => '12'],
        ]);

        static::assertSame(400, $this->browser->getResponse()->getStatusCode(), substr((string) $this->browser->getResponse()->getContent(), 0, 600));
        $content = str_replace('\\/', '/', (string) $this->browser->getResponse()->getContent());
        static::assertStringContainsString('MVX_AC_PHONE_INVALID', $content);
        static::assertStringContainsString('/mvxActiveCampaign/phone', $content);
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `customer` WHERE `email` = ?', [$email]));

        // without a tick the phone is not checked
        $this->browser->jsonRequest('POST', '/store-api/account/register', $this->registration($email) + ['mvxActiveCampaign' => ['phone' => '12']]);
        static::assertSame(200, $this->browser->getResponse()->getStatusCode(), (string) $this->browser->getResponse()->getContent());
        static::assertFalse($this->hasRow($email, 'whatsapp'));
    }

    public function testContactWithoutConsentHasNoFlagAndUnusablePhonesAreNotSent(): void
    {
        $withPhone = $this->newCustomer('600-123-456');
        $this->newRecipient($withPhone, 'optIn');
        $garbage = $this->newCustomer('call me maybe');
        $this->processor()->process(\Mvx\ActiveCampaign\Sync\State\SyncEntity::Customer, [$withPhone, $garbage]);
        $this->runQueue();

        $sync = $this->lastSync($this->emailOf($withPhone));
        static::assertSame('+48600123456', $sync['phone']);
        static::assertSame([], array_intersect(array_keys($sync['fields']), ConsentChannel::perstags()), 'AC2: no consent flag without consent, also with e-mail consent');
        static::assertArrayNotHasKey((string) self::SMS_LIST, $this->listCalls(), 'AC2: no SMS list');
        static::assertNotContains('sw-sms-consent', $this->createdTags());
        static::assertNull($this->lastSync($this->emailOf($garbage))['phone'], 'a number that cannot be normalised is not sent');
    }

    public function testWithdrawalThroughTheStoreApiUpdatesActiveCampaign(): void
    {
        $customerId = $this->loginCustomer('0600 123 456');

        $consents = $this->call('GET', '/store-api/mvx-active-campaign/channel-consents');
        static::assertTrue($consents['available']);
        static::assertSame('+48600123456', $consents['phone'], 'prefilled from the billing address');
        static::assertSame(['none', 'none'], array_column(self::list($consents['channels']), 'status'));

        $this->call('PATCH', '/store-api/mvx-active-campaign/channel-consents', ['channels' => ['fax' => true]]);
        static::assertSame(400, $this->browser->getResponse()->getStatusCode());
        $this->call('PATCH', '/store-api/mvx-active-campaign/channel-consents', ['channels' => ['sms' => true], 'phone' => 'nope']);
        static::assertSame(400, $this->browser->getResponse()->getStatusCode());
        static::assertStringContainsString('MVX_AC_PHONE_INVALID', (string) $this->browser->getResponse()->getContent());

        $consents = $this->call('PATCH', '/store-api/mvx-active-campaign/channel-consents', ['channels' => ['sms' => true, 'whatsapp' => true], 'phone' => '+48 601 000 111']);
        static::assertSame(200, $this->browser->getResponse()->getStatusCode());
        static::assertSame(['granted', 'granted'], array_column(self::list($consents['channels']), 'status'));
        $this->runQueue();
        $sync = $this->lastSync($this->emailOf($customerId));
        static::assertSame('+48601000111', $sync['phone'], 'the consented number wins over the billing number');
        static::assertSame(['granted', 'granted'], [$sync['fields']['SW_SMS_CONSENT'] ?? null, $sync['fields']['SW_WHATSAPP_CONSENT'] ?? null]);
        static::assertSame(1, $this->listCalls()[(string) self::SMS_LIST] ?? null);

        $consents = $this->call('PATCH', '/store-api/mvx-active-campaign/channel-consents', ['channels' => ['sms' => false]]);
        static::assertSame(['withdrawn', 'granted'], array_column(self::list($consents['channels']), 'status'));
        $row = $this->row($this->emailOf($customerId), 'sms');
        static::assertSame(['withdrawn', 'store_api'], [$row['status'], $row['source']]);
        static::assertNotNull($row['withdrawn_at']);
        $history = json_decode($row['history'] ?? '', true);
        static::assertIsArray($history);
        static::assertIsArray($history[0] ?? null);
        static::assertSame('granted', $history[0]['status'] ?? null, 'the proof of the grant stays in the history');

        $this->runQueue();
        $sync = $this->lastSync($this->emailOf($customerId));
        static::assertSame('', $sync['fields']['SW_SMS_CONSENT'] ?? null, 'AC3: the flag is emptied');
        static::assertSame(substr($row['withdrawn_at'] ?? '', 0, 10), $sync['fields']['SW_SMS_CONSENT_DATE'] ?? null);
        static::assertSame('granted', $sync['fields']['SW_WHATSAPP_CONSENT'] ?? null);
        static::assertSame(2, $this->listCalls()[(string) self::SMS_LIST] ?? null, 'AC3: the SMS list is unsubscribed');
        static::assertContains('DELETE contactTags', $this->paths(), 'AC3: the SMS tag is removed');
    }

    public function testAccountPageShowsTheCardAndWithdraws(): void
    {
        $customerId = $this->newCustomer('600123456');
        $email = $this->emailOf($customerId);
        $this->service(ChannelConsentUpdater::class)->grant($this->channelId, $email, $customerId, [ConsentChannel::Sms], '+48600123456', 'registration', ['sms' => 'SMS text'], null, Context::createDefaultContext());

        $storefront = KernelLifecycleManager::createBrowser(KernelLifecycleManager::getKernel());
        $storefront->request('POST', 'http://' . $this->host . '/account/login', ['username' => $email, 'password' => self::PASSWORD, 'redirectTo' => 'frontend.account.home.page']);
        static::assertSame(302, $storefront->getResponse()->getStatusCode());
        $storefront->request('GET', 'http://' . $this->host . '/account');
        static::assertStringContainsString('/account/mvx-active-campaign/preferences', (string) $storefront->getResponse()->getContent(), 'menu entry without manageable lists');

        $storefront->request('GET', 'http://' . $this->host . '/account/mvx-active-campaign/preferences');
        $html = (string) $storefront->getResponse()->getContent();
        static::assertSame(200, $storefront->getResponse()->getStatusCode());
        static::assertStringContainsString('name="channels[sms]"', $html);
        static::assertStringContainsString('name="channels[whatsapp]"', $html);
        static::assertStringContainsString('value="+48600123456"', $html);

        $storefront->request('POST', 'http://' . $this->host . '/account/mvx-active-campaign/channel-consents', ['channels' => ['whatsapp' => '1'], 'phone' => '+48600123456']);
        static::assertSame(302, $storefront->getResponse()->getStatusCode());
        static::assertSame(['withdrawn', 'account'], [$this->row($email, 'sms')['status'], $this->row($email, 'sms')['source']]);
        static::assertSame(['granted', 'account'], [$this->row($email, 'whatsapp')['status'], $this->row($email, 'whatsapp')['source']]);

        $storefront->request('GET', 'http://' . $this->host . '/account/logout');
        $storefront->request('GET', 'http://' . $this->host . '/account/login');
        $html = (string) $storefront->getResponse()->getContent();
        static::assertStringContainsString('name="mvxActiveCampaign[channels][sms]"', $html, 'checkbox at registration');
        static::assertStringContainsString('name="mvxActiveCampaign[phone]"', $html);
    }

    public function testCheckoutCaptureUsesTheBillingNumber(): void
    {
        $customerId = $this->newCustomer('0151 2345678', 'DE');
        $this->placeOrderWithField($customerId, ['channels' => ['sms' => '1']]);

        $row = $this->row($this->emailOf($customerId), 'sms');
        static::assertSame(['granted', '+491512345678', 'checkout'], [$row['status'], $row['phone'], $row['source']]);

        // capture point switched off: nothing is stored
        $this->settings(['enabled' => true, 'channels' => ['sms', 'whatsapp'], 'capturePoints' => ['registration']]);
        $this->placeOrderWithField($customerId, ['channels' => ['whatsapp' => '1']]);
        static::assertFalse($this->hasRow($this->emailOf($customerId), 'whatsapp'));
    }

    public function testCmsFormRecordsTheConsentWhenProcessed(): void
    {
        $this->service(SystemConfigService::class)->set(Module::CmsForms->configKey(), true);
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'cmsForms' => true]);
        $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `double_opt_in_mode` = \'none\' WHERE `id` = ?', [Uuid::fromHexToBytes($this->connectionId)]);
        $this->resetConnections();
        $slotId = $this->createForm();

        $this->browser->jsonRequest('POST', '/store-api/mvx-active-campaign/form/' . $slotId, ['fields' => ['email' => 'form@example.com', 'phone' => 'abc'], 'consent' => true, 'channelConsents' => ['sms' => true]]);
        static::assertSame(400, $this->browser->getResponse()->getStatusCode());
        static::assertStringContainsString('/fields/phone', str_replace('\\/', '/', (string) $this->browser->getResponse()->getContent()));

        $this->browser->jsonRequest('POST', '/store-api/mvx-active-campaign/form/' . $slotId, ['fields' => ['email' => 'form@example.com', 'phone' => '+48 600 123 456'], 'consent' => true, 'channelConsents' => ['sms' => true, 'whatsapp' => true]]);
        static::assertSame(200, $this->browser->getResponse()->getStatusCode(), (string) $this->browser->getResponse()->getContent());
        static::assertFalse($this->hasRow('form@example.com', 'sms'), 'stored when the submission is processed');

        $messages = array_values(array_filter(array_map(static fn ($envelope): object => $envelope->getMessage(), [...$this->memoryTransport(QueueName::LIVE)->getSent()]), static fn (object $message): bool => $message instanceof SubmitFormMessage));
        static::assertCount(1, $messages);
        $this->activeCampaign->requests = [];
        $this->service(SubmitFormHandler::class)($messages[0]);

        $row = $this->row('form@example.com', 'sms');
        static::assertSame(['granted', '+48600123456', 'form', 'Get texts'], [$row['status'], $row['phone'], $row['source'], $row['consent_text']]);
        static::assertFalse($this->hasRow('form@example.com', 'whatsapp'), 'the form offers SMS only');
        $sync = $this->lastSync('form@example.com');
        static::assertSame('+48600123456', $sync['phone']);
        static::assertSame('granted', $sync['fields']['SW_SMS_CONSENT'] ?? null);
        static::assertContains('sw-sms-consent', $this->createdTags());
    }

    public function testActiveCampaignWithdrawalsAreAppliedAndGrantsIgnored(): void
    {
        $customerId = $this->newCustomer('600123456');
        $email = $this->emailOf($customerId);
        $updater = $this->service(ChannelConsentUpdater::class);
        $updater->grant($this->channelId, $email, $customerId, [ConsentChannel::Sms, ConsentChannel::WhatsApp], '+48600123456', 'account', [], null, Context::createDefaultContext());
        $connection = $this->connection();

        $this->service(SubscriptionEventHandler::class)->handle(new WebhookPayload('unsubscribe', '901', $email, '5', 'contact', new \DateTimeImmutable()), $connection);
        static::assertSame('granted', $this->row($email, 'sms')['status'], 'another list');
        $result = $this->service(SubscriptionEventHandler::class)->handle(new WebhookPayload('unsubscribe', '901', $email, (string) self::SMS_LIST, 'contact', new \DateTimeImmutable()), $connection);
        static::assertStringContainsString('SMS consent withdrawn', $result->reason ?? '');
        static::assertSame(['withdrawn', 'activecampaign'], [$this->row($email, 'sms')['status'], $this->row($email, 'sms')['source']]);

        $this->service(SubscriptionEventHandler::class)->handle(new WebhookPayload('subscribe', '901', $email, (string) self::SMS_LIST, 'contact', new \DateTimeImmutable()), $connection);
        static::assertSame('withdrawn', $this->row($email, 'sms')['status'], 'a grant from ActiveCampaign is never accepted');
        $this->service(UpdateEventHandler::class)->handle(new WebhookPayload('update', '901', $email, null, null, new \DateTimeImmutable(), ['SW_SMS_CONSENT' => 'granted']), $connection);
        static::assertSame('withdrawn', $this->row($email, 'sms')['status']);

        $this->service(UpdateEventHandler::class)->handle(new WebhookPayload('update', '901', $email, null, null, new \DateTimeImmutable(), ['SW_WHATSAPP_CONSENT' => '']), $connection);
        static::assertSame(['withdrawn', 'activecampaign'], [$this->row($email, 'whatsapp')['status'], $this->row($email, 'whatsapp')['source']]);
    }

    public function testPhoneMinimisationSwitchBlocksTheFeature(): void
    {
        $customerId = $this->newCustomer('600123456');
        $this->service(ChannelConsentUpdater::class)->grant($this->channelId, $this->emailOf($customerId), $customerId, [ConsentChannel::Sms], '+48600123456', 'account', [], null, Context::createDefaultContext());

        // the connection write is refused while the feature is on
        $this->expectWriteFails(fn () => $this->repo('activecampaign_connection')->update([['id' => $this->connectionId, 'personalData' => ['names' => true, 'phone' => false, 'identifyVisitors' => true]]], Context::createDefaultContext()));

        $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `personal_data` = ? WHERE `id` = ?', ['{"phone": false}', Uuid::fromHexToBytes($this->connectionId)]);
        $this->service(ContactSettingsProvider::class)->reset();
        $this->service(ChannelConsentSettingsProvider::class)->reset();
        static::assertNull($this->service(ChannelConsentSettingsProvider::class)->active($this->connectionId));

        $this->processor()->process(\Mvx\ActiveCampaign\Sync\State\SyncEntity::Customer, [$customerId]);
        $this->runQueue();
        $sync = $this->lastSync($this->emailOf($customerId));
        static::assertNull($sync['phone']);
        static::assertSame([], array_intersect(array_keys($sync['fields']), ConsentChannel::perstags()));

        $this->browser->jsonRequest('POST', '/store-api/account/register', $this->registration('min-' . substr(Uuid::randomHex(), 0, 8) . '@example.com') + ['mvxActiveCampaign' => ['channels' => ['sms' => true], 'phone' => '600123456']]);
        static::assertSame(200, $this->browser->getResponse()->getStatusCode());
        static::assertSame(1, $this->countRows('SELECT COUNT(*) FROM `activecampaign_channel_consent`'), 'nothing is captured');

        $response = $this->service(ChannelConsentController::class)->saveSettings($this->connectionId, new Request([], ['enabled' => true, 'channels' => ['sms']]));
        static::assertSame(400, $response->getStatusCode());
        static::assertStringContainsString('PHONE_NOT_SENT', (string) $response->getContent());
    }

    public function testErasureAndExport(): void
    {
        $customerId = $this->newCustomer('600123456');
        $email = $this->emailOf($customerId);
        $updater = $this->service(ChannelConsentUpdater::class);
        $updater->grant($this->channelId, $email, $customerId, [ConsentChannel::Sms], '+48600123456', 'account', ['sms' => 'SMS text'], '127.0.0.1', Context::createDefaultContext());
        $updater->withdraw($this->channelId, $email, $customerId, [ConsentChannel::Sms], 'account', null, Context::createDefaultContext());
        $updater->grant($this->channelId, 'other@example.com', null, [ConsentChannel::Sms], '+48600000000', 'form', [], null, Context::createDefaultContext());

        $subject = new ErasureSubject([$email], [$customerId]);
        $export = $this->service(SubjectDataExporter::class)->export($subject, false);
        $local = \is_array($export['local'] ?? null) ? $export['local'] : [];
        $rows = \is_array($local['channelConsents'] ?? null) ? $local['channelConsents'] : [];
        static::assertCount(1, $rows);
        static::assertIsArray($rows[0]);
        static::assertSame(['sms', 'withdrawn', 'SMS text'], [$rows[0]['channel'], $rows[0]['status'], \is_array($rows[0]['history']) && \is_array($rows[0]['history'][0]) ? $rows[0]['history'][0]['consentText'] : null]);
        $consents = \is_array($export['consents'] ?? null) ? $export['consents'] : [];
        static::assertArrayHasKey('sms', $consents);
        static::assertArrayHasKey('whatsapp', $consents);

        // deleting the customer keeps the proof until the erasure
        $this->repo('customer')->delete([['id' => $customerId]], Context::createDefaultContext());
        static::assertNull($this->row($email, 'sms')['customer_id']);
        static::assertSame(1, $this->service(ChannelConsentData::class)->erase(new ErasureSubject([$email], []), new \DateTimeImmutable()));
        static::assertFalse($this->hasRow($email, 'sms'));
        static::assertTrue($this->hasRow('other@example.com', 'sms'));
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

    /**
     * @param array<string, mixed> $data
     */
    private function settings(array $data): void
    {
        $settings = ChannelConsentSettings::fromArray($data);
        static::assertSame([], $settings['errors']);
        $this->service(ChannelConsentSettingsProvider::class)->save($this->connectionId, $settings['settings']);
    }

    private function connection(): \Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity
    {
        $connection = $this->service(\Mvx\ActiveCampaign\Connection\ConnectionResolver::class)->get($this->connectionId, Context::createDefaultContext());
        static::assertNotNull($connection);

        return $connection;
    }

    private function expectWriteFails(callable $write): void
    {
        try {
            $write();
        } catch (\Throwable $e) {
            static::assertStringContainsString('SMS/WhatsApp', $e->getMessage() . ' ' . json_encode(method_exists($e, 'getErrors') ? $e->getErrors() : []));

            return;
        }
        static::fail('The write was not refused.');
    }

    /**
     * @return array{status: ?string, phone: ?string, source: ?string, consent_text: ?string, text_version: ?string, ip_hash: ?string, granted_at: ?string, withdrawn_at: ?string, history: ?string, customer_id: ?string}
     */
    private function row(string $email, string $channel): array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT `status`, `phone`, `source`, `consent_text`, `text_version`, `ip_hash`, `granted_at`, `withdrawn_at`, `history`, LOWER(HEX(`customer_id`)) AS `customer_id`
             FROM `activecampaign_channel_consent` WHERE `email` = ? AND `channel` = ?',
            [mb_strtolower($email), $channel],
        );
        static::assertIsArray($row, 'no ' . $channel . ' consent of ' . $email);
        $text = static fn (string $key): ?string => \is_string($row[$key] ?? null) && $row[$key] !== '' ? $row[$key] : null;

        return [
            'status' => $text('status'),
            'phone' => $text('phone'),
            'source' => $text('source'),
            'consent_text' => $text('consent_text'),
            'text_version' => $text('text_version'),
            'ip_hash' => $text('ip_hash'),
            'granted_at' => $text('granted_at'),
            'withdrawn_at' => $text('withdrawn_at'),
            'history' => $text('history'),
            'customer_id' => $text('customer_id'),
        ];
    }

    private function hasRow(string $email, string $channel): bool
    {
        return $this->db()->fetchOne('SELECT 1 FROM `activecampaign_channel_consent` WHERE `email` = ? AND `channel` = ?', [mb_strtolower($email), $channel]) !== false;
    }

    /**
     * @return array{phone: ?string, fields: array<string, string>} the last contact/sync of the address, field values by personalization tag
     */
    private function lastSync(string $email): array
    {
        $perstags = array_flip($this->fields);
        $found = null;
        foreach ($this->activeCampaign->requests as $request) {
            if ($request['path'] !== 'contact/sync') {
                continue;
            }
            $body = json_decode(\is_string($request['body']) ? $request['body'] : '', true);
            $contact = \is_array($body) && \is_array($body['contact'] ?? null) ? $body['contact'] : [];
            if (\is_string($contact['email'] ?? null) && mb_strtolower($contact['email']) === mb_strtolower($email)) {
                $found = $contact;
            }
        }
        static::assertIsArray($found, 'no contact/sync for ' . $email);
        $fields = [];
        foreach (\is_array($found['fieldValues'] ?? null) ? $found['fieldValues'] : [] as $value) {
            if (\is_array($value) && is_numeric($value['field'] ?? null)) {
                $fields[$perstags[(int) $value['field']] ?? (string) $value['field']] = \is_scalar($value['value'] ?? null) ? (string) $value['value'] : '';
            }
        }

        return ['phone' => \is_string($found['phone'] ?? null) && $found['phone'] !== '' ? $found['phone'] : null, 'fields' => $fields];
    }

    /**
     * @return array<string, int>
     */
    private function listCalls(): array
    {
        $lists = [];
        foreach ($this->activeCampaign->requests as $request) {
            if ($request['method'] . ' ' . $request['path'] !== 'POST contactLists') {
                continue;
            }
            $body = json_decode(\is_string($request['body']) ? $request['body'] : '', true);
            $entry = \is_array($body) && \is_array($body['contactList'] ?? null) ? $body['contactList'] : [];
            $lists[\is_scalar($entry['list'] ?? null) ? (string) $entry['list'] : ''] = is_numeric($entry['status'] ?? null) ? (int) $entry['status'] : 0;
        }

        return $lists;
    }

    /**
     * @return list<string>
     */
    private function createdTags(): array
    {
        $tags = [];
        foreach ($this->activeCampaign->requests as $request) {
            if ($request['method'] . ' ' . $request['path'] === 'POST tags') {
                $body = json_decode(\is_string($request['body']) ? $request['body'] : '', true);
                $tag = \is_array($body) && \is_array($body['tag'] ?? null) ? ($body['tag']['tag'] ?? null) : null;
                $tags[] = \is_string($tag) ? $tag : '';
            }
        }

        return $tags;
    }

    /**
     * @return list<string> "METHOD path" with the id of the path removed
     */
    private function paths(): array
    {
        return array_map(static fn (array $request): string => $request['method'] . ' ' . preg_replace('#/\d+$#', '', $request['path']), $this->activeCampaign->requests);
    }

    /**
     * @param mixed $value
     *
     * @return list<array<string, mixed>>
     */
    private static function list(mixed $value): array
    {
        static::assertIsArray($value);

        /** @var list<array<string, mixed>> $value */
        return array_values($value);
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

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private function loginCustomer(string $phone): string
    {
        $customerId = $this->newCustomer($phone);
        $this->browser->jsonRequest('POST', '/store-api/account/login', ['email' => $this->emailOf($customerId), 'password' => self::PASSWORD]);
        $token = $this->browser->getResponse()->headers->get(PlatformRequest::HEADER_CONTEXT_TOKEN);
        static::assertIsString($token, (string) $this->browser->getResponse()->getContent());
        $this->browser->setServerParameter('HTTP_SW_CONTEXT_TOKEN', $token);

        return $customerId;
    }

    private function countryId(string $iso): string
    {
        $id = $this->db()->fetchOne('SELECT LOWER(HEX(`id`)) FROM `country` WHERE `iso` = ?', [$iso]);
        static::assertIsString($id);
        $this->db()->executeStatement('INSERT IGNORE INTO `sales_channel_country` (`sales_channel_id`, `country_id`) VALUES (?, ?)', [Uuid::fromHexToBytes($this->channelId), Uuid::fromHexToBytes($id)]);

        return $id;
    }

    private function newCustomer(?string $phone, string $country = 'PL'): string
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
                'countryId' => $this->countryId($country),
                'salutationId' => $this->getValidSalutationId(),
                'firstName' => 'Sam',
                'lastName' => 'Sender',
                'street' => 'Ulica 1',
                'zipcode' => '00-001',
                'city' => 'Warszawa',
                'phoneNumber' => $phone,
            ]],
            'customerNumber' => 'SMS-' . substr($id, 0, 8),
            'email' => 'sms-' . $id . '@example.com',
            'password' => self::PASSWORD,
            'firstName' => 'Sam',
            'lastName' => 'Sender',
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
            'confirmedAt' => new \DateTimeImmutable(),
        ]], Context::createDefaultContext());
    }

    private function emailOf(string $customerId): string
    {
        $email = $this->db()->fetchOne('SELECT `email` FROM `customer` WHERE `id` = ?', [Uuid::fromHexToBytes($customerId)]);
        static::assertIsString($email);

        return $email;
    }

    /**
     * @return array<string, mixed>
     */
    private function registration(string $email): array
    {
        return [
            'guest' => false,
            'salutationId' => $this->getValidSalutationId(),
            'firstName' => 'Rita',
            'lastName' => 'Register',
            'email' => $email,
            'password' => self::PASSWORD,
            'acceptedDataProtection' => true,
            'storefrontUrl' => 'http://' . $this->host,
            'billingAddress' => ['countryId' => $this->countryId('PL'), 'street' => 'Ulica 1', 'zipcode' => '00-001', 'city' => 'Warszawa', 'firstName' => 'Rita', 'lastName' => 'Register', 'salutationId' => $this->getValidSalutationId()],
        ];
    }

    /**
     * @param array<string, mixed> $field
     */
    private function placeOrderWithField(string $customerId, array $field): void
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

    private function createForm(): string
    {
        $slotId = Uuid::randomHex();
        $values = [
            'connectionId' => $this->connectionId,
            'fields' => [['target' => 'email', 'label' => 'E-mail', 'required' => true], ['target' => 'phone', 'label' => 'Phone']],
            'consent' => true,
            'channelConsent' => 'sms',
            'smsConsentText' => 'Get texts',
        ];
        $config = [];
        foreach ($values as $name => $value) {
            $config[$name] = ['source' => 'static', 'value' => $value];
        }
        $this->repo('cms_page')->create([[
            'name' => 'SMS form',
            'type' => 'landingpage',
            'sections' => [['position' => 0, 'type' => 'default', 'blocks' => [[
                'position' => 0,
                'type' => 'mvx-ac-form',
                'sectionPosition' => 'main',
                'slots' => [['id' => $slotId, 'type' => 'mvx-ac-form', 'slot' => 'content', 'config' => $config]],
            ]]]],
        ]], Context::createDefaultContext());

        return $slotId;
    }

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
}
