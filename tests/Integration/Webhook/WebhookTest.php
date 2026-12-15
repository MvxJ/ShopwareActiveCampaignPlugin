<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Webhook;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Removal\ConnectionRemover;
use Mvx\ActiveCampaign\Connection\Removal\WebhookCleanup;
use Mvx\ActiveCampaign\Contact\Consent\RemoteOptOutGuard;
use Mvx\ActiveCampaign\Contact\Delete\DeleteContactHandler;
use Mvx\ActiveCampaign\Contact\Delete\DeleteContactMessage;
use Mvx\ActiveCampaign\Contact\Settings\ContactSettingsProvider;
use Mvx\ActiveCampaign\Lifecycle\Uninstall\UninstallCleanerFactory;
use Mvx\ActiveCampaign\Lifecycle\Uninstall\WebhookUninstallCleaner;
use Mvx\ActiveCampaign\Mapping\Field\FieldMappingProvider;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingResolver;
use Mvx\ActiveCampaign\MvxActiveCampaign;
use Mvx\ActiveCampaign\Sync\Engine\SyncRecordsHandler;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Mvx\ActiveCampaign\Tests\Fixtures\Webhook\WebhookFixtures;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\TestPayloadBuilder;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use Mvx\ActiveCampaign\Webhook\Controller\WebhookController;
use Mvx\ActiveCampaign\Webhook\Entity\RemoteContactEntity;
use Mvx\ActiveCampaign\Webhook\Inbound\EchoSuppressor;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookEventStore;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;
use Mvx\ActiveCampaign\Webhook\Queue\ProcessWebhookEventHandler;
use Mvx\ActiveCampaign\Webhook\Queue\ProcessWebhookEventMessage;
use Mvx\ActiveCampaign\Webhook\Queue\WebhookEventRequeuer;
use Mvx\ActiveCampaign\Webhook\Security\WebhookTokenStore;
use Mvx\ActiveCampaign\Webhook\Setup\WebhookRegistrar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Migration\MigrationCollection;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\KernelPluginCollection;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\KernelLifecycleManager;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Response;

/**
 * Webhooks against a fake ActiveCampaign, with real HTTP requests to the endpoint: token and
 * signature checks (403 + log), 202 and the inbox (a repeated delivery is stored once), unsubscribe
 * to optOut in the live lane without any request back to ActiveCampaign (loop prevention), the
 * remote opt-out guard of free lists, subscribe sources, inbound field mapping, tags, stale and lost
 * events, and the registration, refresh and removal of the webhook (connection delete, uninstall,
 * commands).
 */
#[CoversClass(WebhookController::class)]
#[CoversClass(ProcessWebhookEventHandler::class)]
#[CoversClass(EchoSuppressor::class)]
#[CoversClass(WebhookRegistrar::class)]
#[CoversClass(WebhookCleanup::class)]
#[CoversClass(WebhookUninstallCleaner::class)]
#[CoversClass(RemoteOptOutGuard::class)]
final class WebhookTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    private const EMAIL = 'anna@example.com';

    private string $token;

    private TestHandler $logs;

    /** @var array<string, int> handled envelopes per transport */
    private array $handled = [];

    protected function setUp(): void
    {
        $this->setUpIndexing([TestDefaults::SALES_CHANNEL], false);
        TestPayloadBuilder::reset(false);
        $this->handled = [];
        $this->config()->set(Module::Webhooks->configKey(), true);
        $this->config()->set(ConfigKey::WEBHOOK_BASE_URL, 'https://shop.example');
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'webhooks' => true]);
        $this->setConnectionColumn('default_list_id', '7');
        $this->token = $this->service(WebhookTokenStore::class)->ensure($this->connectionId);

        $logger = static::getContainer()->get('monolog.logger.activecampaign');
        static::assertInstanceOf(Logger::class, $logger);
        $this->logs = new TestHandler();
        $logger->pushHandler($this->logs);
    }

    protected function tearDown(): void
    {
        $logger = static::getContainer()->get('monolog.logger.activecampaign');
        static::assertInstanceOf(Logger::class, $logger);
        $logger->popHandler();
        $this->tearDownIndexing();
    }

    public function testWrongTokenIsRefusedLoggedAndNotStored(): void
    {
        $response = $this->post(WebhookFixtures::data('unsubscribe'), 'wrong-token');

        static::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        static::assertTrue($this->logs->hasWarningThatContains('ActiveCampaign webhook refused'));
        $record = $this->logs->getRecords()[0];
        static::assertSame($this->connectionId, self::arr($record['context'])['connectionId'] ?? null);
        static::assertStringNotContainsString('wrong-token', json_encode($record['context'], \JSON_THROW_ON_ERROR), 'the token is never logged');
        static::assertSame(0, $this->inboxRows());

        static::assertSame(Response::HTTP_FORBIDDEN, $this->post(WebhookFixtures::data('unsubscribe'), $this->token, Uuid::randomHex())->getStatusCode(), 'token of another connection');
        static::assertSame(Response::HTTP_FORBIDDEN, $this->post(WebhookFixtures::data('unsubscribe'), $this->token, signature: 'abc')->getStatusCode(), 'bad signature');
        static::assertSame(0, $this->inboxRows());
    }

    public function testRouteNeedsNoAuthenticationAcceptsSignaturesAndOnlyPost(): void
    {
        $body = WebhookFixtures::body('update');
        $signature = base64_encode(hash_hmac('sha256', $body, WebhookTokenStore::signingSecret($this->token), true));

        $response = $this->post(WebhookFixtures::data('update'), $this->token, signature: $signature, body: $body);
        static::assertSame(Response::HTTP_ACCEPTED, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame('accepted', self::arr(json_decode((string) $response->getContent(), true))['status'] ?? null);

        $browser = KernelLifecycleManager::createBrowser(KernelLifecycleManager::getKernel());
        $browser->setServerParameters([]);
        $browser->request('GET', $this->url($this->token));
        static::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $browser->getResponse()->getStatusCode());
    }

    public function testUnsubscribeOptsOutInTheLiveLaneWithoutCallingActiveCampaign(): void
    {
        $recipientId = $this->newRecipient(self::EMAIL, 'direct');
        $this->runQueue();
        $remoteId = $this->state(SyncEntity::NewsletterRecipient, $recipientId)?->remoteId;
        static::assertNotNull($remoteId);

        $response = $this->post(WebhookFixtures::data('unsubscribe', $remoteId));
        static::assertSame(Response::HTTP_ACCEPTED, $response->getStatusCode());
        $messages = $this->webhookMessages();
        static::assertCount(1, $messages, 'one message on the live transport');

        $this->runQueue();
        static::assertSame('optOut', $this->recipientStatus($recipientId));
        static::assertSame([], $this->calls(), 'no request back to ActiveCampaign');
        $state = $this->state(SyncEntity::NewsletterRecipient, $recipientId);
        static::assertSame(SyncStatus::Synced, $state?->status, 'the change is adopted as synced');
        static::assertSame(2, (\is_array($state->remoteRefs['lists'] ?? null) ? $state->remoteRefs['lists'] : [])['7'] ?? null);
        static::assertSame('processed', $this->db()->fetchOne('SELECT `status` FROM `activecampaign_webhook_event`'));

        // a later change of the record is a normal sync and does not repeat the unsubscribe
        $this->repo('newsletter_recipient')->update([['id' => $recipientId, 'firstName' => 'Anna']], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame(['POST contact/sync'], $this->calls());
    }

    public function testRepeatedDeliveryIsStoredAndAppliedOnce(): void
    {
        $recipientId = $this->newRecipient(self::EMAIL, 'direct');
        $this->runQueue();
        $remoteId = (string) $this->state(SyncEntity::NewsletterRecipient, $recipientId)?->remoteId;

        $first = $this->post(WebhookFixtures::data('unsubscribe', $remoteId));
        $second = $this->post(WebhookFixtures::data('unsubscribe', $remoteId));

        static::assertSame([Response::HTTP_ACCEPTED, Response::HTTP_ACCEPTED], [$first->getStatusCode(), $second->getStatusCode()]);
        static::assertSame('duplicate', self::arr(json_decode((string) $second->getContent(), true))['status'] ?? null);
        static::assertSame(1, $this->inboxRows());
        static::assertCount(1, $this->webhookMessages());

        // a duplicate message of the same event does nothing either
        $this->runQueue();
        $this->handler(ProcessWebhookEventHandler::class)($this->webhookMessages()[0]);
        static::assertSame('optOut', $this->recipientStatus($recipientId));
        static::assertSame([], $this->calls());
    }

    public function testFreeListUnsubscribeIsKeptWhenTheCustomerChangesLater(): void
    {
        $this->addListMapping('22', 'customer', ['requiresConsent' => false]);
        $customerId = $this->newCustomerId();
        $this->runQueue();
        static::assertContains('POST contactLists', $this->calls());
        $remoteId = (string) $this->state(SyncEntity::Customer, $customerId)?->remoteId;

        $data = WebhookFixtures::data('unsubscribe', $remoteId, $this->customerEmail($customerId));
        $data['list'] = '22';
        $this->post($data);
        $this->runQueue();
        static::assertSame([], $this->calls(), 'free list: nothing to send back');

        $this->repo('customer')->update([['id' => $customerId, 'lastName' => 'Changed']], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame(['POST contact/sync'], $this->calls(), 'the free list is not set active again');
    }

    public function testUnsubscribeFromAManageableListChangesOnlyTheListPreference(): void
    {
        $this->addListMapping('22', 'customer', ['requiresConsent' => true, 'customerManageable' => true]);
        $customerId = $this->newCustomerId();
        $recipientId = $this->newRecipient($this->customerEmail($customerId), 'direct');
        $this->runQueue();
        $remoteId = (string) $this->state(SyncEntity::Customer, $customerId)?->remoteId;

        // manageable list: a list preference, the newsletter consent stays
        $data = WebhookFixtures::data('unsubscribe', $remoteId, $this->customerEmail($customerId));
        $data['list'] = '22';
        $this->post($data);
        $this->runQueue();
        static::assertSame('direct', $this->recipientStatus($recipientId));
        static::assertSame([], $this->calls(), 'nothing to send back');
        static::assertSame(
            ['22', 'unsubscribed', 'activecampaign'],
            array_values((array) $this->db()->fetchAssociative('SELECT `list_id`, `status`, `source` FROM `activecampaign_list_preference` WHERE `customer_id` = ?', [Uuid::fromHexToBytes($customerId)])),
        );
        $this->repo('customer')->update([['id' => $customerId, 'lastName' => 'Changed']], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame(['POST contact/sync'], $this->calls(), 'the list is not set active again');

        // list without "customer can manage": the newsletter consent is withdrawn as before
        $data = WebhookFixtures::data('unsubscribe', $remoteId, $this->customerEmail($customerId));
        $data['list'] = '7';
        $data['date_time'] = (new \DateTimeImmutable('+1 minute'))->format(\DATE_ATOM);
        $this->post($data);
        $this->runQueue();
        static::assertSame('optOut', $this->recipientStatus($recipientId));
    }

    public function testSubscribeGrantsConsentOnlyFromTheConfiguredSources(): void
    {
        $recipientId = $this->newRecipient(self::EMAIL, 'direct');
        $this->runQueue();
        $this->repo('newsletter_recipient')->update([['id' => $recipientId, 'status' => 'optOut']], Context::createDefaultContext());
        $this->runQueue();
        $remoteId = (string) $this->state(SyncEntity::NewsletterRecipient, $recipientId)?->remoteId;

        $admin = WebhookFixtures::data('subscribe', $remoteId);
        $admin['initiated_by'] = $admin['initiated_from'] = 'admin';
        $admin['date_time'] = '2026-12-14T11:00:00+00:00';
        $this->post($admin);
        $this->runQueue();
        static::assertSame('optOut', $this->recipientStatus($recipientId), 'an ActiveCampaign user cannot grant consent');

        $public = WebhookFixtures::data('subscribe', $remoteId);
        $public['date_time'] = '2026-12-14T11:05:00+00:00';
        $this->post($public);
        $this->runQueue();
        static::assertSame('optIn', $this->recipientStatus($recipientId));
        static::assertSame('2026-12-14 11:05:00', substr(self::text($this->db()->fetchOne('SELECT `confirmed_at` FROM `newsletter_recipient` WHERE `id` = ?', [Uuid::fromHexToBytes($recipientId)])), 0, 19));
        static::assertSame([], $this->calls());

        // an older event is stale
        $stale = WebhookFixtures::data('unsubscribe', $remoteId);
        $stale['date_time'] = '2026-12-14T10:00:00+00:00';
        $this->post($stale);
        $this->runQueue();
        static::assertSame('optIn', $this->recipientStatus($recipientId));
        static::assertSame('stale', $this->db()->fetchOne('SELECT `error` FROM `activecampaign_webhook_event` WHERE `type` = ? ORDER BY `received_at` DESC LIMIT 1', ['unsubscribe']));
    }

    public function testUpdateWritesInboundMappingsIntoTheCustomerWithoutCallingActiveCampaign(): void
    {
        $this->addFieldMapping('firstName', 'field', 'customer.firstName', 'both');
        $this->addFieldMapping('field:7', 'custom_field', 'customer.customFields.mvx_tier', 'in');
        $customerId = $this->newCustomerId();
        $this->runQueue();
        $remoteId = (string) $this->state(SyncEntity::Customer, $customerId)?->remoteId;

        $this->post(WebhookFixtures::data('update', $remoteId, $this->customerEmail($customerId), '7'));
        $this->runQueue();

        $row = $this->db()->fetchAssociative('SELECT `first_name`, `custom_fields` FROM `customer` WHERE `id` = ?', [Uuid::fromHexToBytes($customerId)]);
        static::assertIsArray($row);
        static::assertSame('Annabelle', $row['first_name']);
        static::assertSame('Gold', self::arr(json_decode(self::text($row['custom_fields']), true))['mvx_tier'] ?? null);
        static::assertSame([], $this->calls(), 'no request back to ActiveCampaign');
        static::assertSame(SyncStatus::Synced, $this->state(SyncEntity::Customer, $customerId)?->status);
    }

    public function testTagsAreStoredAndReadableThroughTheCustomerExtension(): void
    {
        $customerId = $this->newCustomerId();
        $this->runQueue();
        $remoteId = (string) $this->state(SyncEntity::Customer, $customerId)?->remoteId;

        $this->post(WebhookFixtures::data('contact_tag_added', $remoteId, $this->customerEmail($customerId)));
        $this->post(WebhookFixtures::data('contact_tag_removed', $remoteId, $this->customerEmail($customerId)));
        $this->runQueue();

        $criteria = (new Criteria([$customerId]))->addAssociation('activeCampaignRemoteContacts');
        $customer = $this->repo('customer')->search($criteria, Context::createDefaultContext())->first();
        static::assertNotNull($customer);
        $remote = $customer->getExtension('activeCampaignRemoteContacts');
        static::assertInstanceOf(\Countable::class, $remote);
        static::assertCount(1, $remote);
        $first = $remote instanceof \IteratorAggregate ? iterator_to_array($remote)[array_key_first(iterator_to_array($remote))] : null;
        static::assertInstanceOf(RemoteContactEntity::class, $first);
        static::assertSame(['gold'], $first->getTags());
        static::assertSame([], $this->calls());
    }

    public function testUnknownContactsAreIgnoredAndLostMessagesRequeued(): void
    {
        $this->post(WebhookFixtures::data('unsubscribe', '999', 'nobody@example.com'));
        $this->runQueue();
        static::assertSame('unknown_contact', $this->db()->fetchOne('SELECT `error` FROM `activecampaign_webhook_event`'));

        $store = $this->service(WebhookEventStore::class);
        $data = WebhookFixtures::data('bounce');
        $store->insert($this->connectionId, WebhookPayload::fromArray($data), $data, new \DateTimeImmutable('-3 minutes'));
        static::assertSame(1, $this->service(WebhookEventRequeuer::class)->run(new \DateTimeImmutable()));
    }

    public function testWebhookIsRegisteredRefreshedAndRemovedWithTheConnection(): void
    {
        $foreign = $this->activeCampaign->webhooks[1] = ['name' => 'Zapier', 'url' => 'https://zapier.example/hook', 'events' => ['update'], 'sources' => ['api'], 'listid' => 0];

        $this->refreshWebhooks();
        $webhook = $this->ourWebhook();
        static::assertSame('https://shop.example/api/mvx-active-campaign/webhook/' . $this->connectionId . '/' . $this->token, $webhook['url']);
        static::assertSame(['public', 'admin', 'system'], $webhook['sources'], 'never api');
        static::assertContains('unsubscribe', self::arr($webhook['events']));
        static::assertTrue(self::arr(self::arr($webhook['headers'])[0] ?? null)['is_signature'] ?? false);

        $this->activeCampaign->requests = [];
        $this->refreshWebhooks();
        static::assertSame(['GET webhooks'], $this->calls(), 'unchanged: nothing written');

        $this->config()->set(ConfigKey::WEBHOOK_BASE_URL, 'https://tunnel.example');
        $this->activeCampaign->requests = [];
        $this->refreshWebhooks();
        static::assertSame('PUT', $this->activeCampaign->requests[1]['method'] ?? null);
        static::assertStringStartsWith('https://tunnel.example/', self::text($this->ourWebhook()['url']));

        // rotate the token from the administration: the URL changes at once
        $browser = $this->getBrowser();
        $browser->request('POST', '/api/_action/mvx-active-campaign/connection/' . $this->connectionId . '/webhooks/rotate-token');
        static::assertSame(Response::HTTP_OK, $browser->getResponse()->getStatusCode(), (string) $browser->getResponse()->getContent());
        $newToken = $this->service(WebhookTokenStore::class)->read($this->connectionId);
        static::assertNotSame($this->token, $newToken);
        static::assertStringEndsWith('/' . $newToken, self::text($this->ourWebhook()['url']));
        static::assertSame(Response::HTTP_FORBIDDEN, $this->post(WebhookFixtures::data('update'), $this->token)->getStatusCode(), 'the old token stops working');

        // module switched off: removed
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'webhooks' => false]);
        $this->refreshWebhooks();
        static::assertSame([], $this->ourWebhooks());

        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'webhooks' => true]);
        $this->refreshWebhooks();
        static::assertCount(1, $this->ourWebhooks());

        $report = $this->service(ConnectionRemover::class)->remove($this->connectionId, true, false, Context::createDefaultContext());
        static::assertContains(['step' => 'webhooks', 'status' => 'removed', 'message' => null], $report->steps);
        static::assertSame([1 => $foreign], $this->activeCampaign->webhooks, 'other webhooks are not touched');
    }

    public function testUninstallRemovesTheWebhooksAlsoWhenUserDataIsKept(): void
    {
        $this->refreshWebhooks();
        static::assertCount(1, $this->ourWebhooks());

        UninstallCleanerFactory::remote(static::getContainer())->clean($this->uninstallContext(true));

        static::assertSame([], $this->ourWebhooks());
        static::assertTrue($this->connectionExists($this->connectionId), 'local data is kept');
    }

    public function testCommandsRefreshAndCleanUpWebhooks(): void
    {
        $orphanId = Uuid::randomHex();
        $this->activeCampaign->webhooks[1] = ['name' => 'Old', 'url' => 'https://shop.example/api/mvx-active-campaign/webhook/' . $orphanId . '/x', 'events' => ['update'], 'sources' => ['public'], 'listid' => 0];

        $refresh = $this->command('mvx-active-campaign:webhooks:refresh');
        static::assertSame(0, $refresh->execute(['--connection' => $this->connectionId]));
        static::assertCount(1, $this->ourWebhooks());

        $cleanup = $this->command('mvx-active-campaign:cleanup-remote');
        static::assertSame(0, $cleanup->execute(['--connection' => $this->connectionId, '--dry-run' => true, '--orphans' => true]));
        static::assertStringContainsString('would delete webhook', $cleanup->getDisplay());
        static::assertStringContainsString('would delete orphaned webhook 1', $cleanup->getDisplay());
        static::assertCount(2, $this->activeCampaign->webhooks, 'dry run');

        static::assertSame(0, $cleanup->execute(['--connection' => $this->connectionId, '--orphans' => true], ['interactive' => false]));
        static::assertSame([], $this->activeCampaign->webhooks);
    }

    /**
     * @param array<mixed> $data
     */
    private function post(array $data, ?string $token = null, ?string $connectionId = null, ?string $signature = null, ?string $body = null): Response
    {
        $browser = KernelLifecycleManager::createBrowser(KernelLifecycleManager::getKernel());
        $browser->setServerParameters([]);
        $server = ['CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'REMOTE_ADDR' => '203.0.113.' . random_int(1, 250)];
        if ($signature !== null) {
            $server['HTTP_X_MVX_SIGNATURE'] = $signature;
        }
        $browser->request('POST', $this->url($token ?? $this->token, $connectionId), $data, [], $server, $body ?? http_build_query($data));

        return $browser->getResponse();
    }

    private function url(string $token, ?string $connectionId = null): string
    {
        return '/api/mvx-active-campaign/webhook/' . ($connectionId ?? $this->connectionId) . '/' . $token;
    }

    /**
     * Handles the plugin's queued messages (records, deletes, webhook events) until the queues are empty.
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
                $message instanceof AbstractSyncRecordsMessage => $this->handler(SyncRecordsHandler::class)($message),
                $message instanceof DeleteContactMessage => $this->handler(DeleteContactHandler::class)($message),
                $message instanceof ProcessWebhookEventMessage => $this->handler(ProcessWebhookEventHandler::class)($message),
                default => null,
            };
            $this->drainCoreQueue();
        }
        static::fail('The queue did not drain.');
    }

    /**
     * @return list<ProcessWebhookEventMessage>
     */
    private function webhookMessages(): array
    {
        $messages = [];
        foreach ($this->memoryTransport(QueueName::LIVE)->getSent() as $envelope) {
            if ($envelope->getMessage() instanceof ProcessWebhookEventMessage) {
                $messages[] = $envelope->getMessage();
            }
        }

        return $messages;
    }

    private function refreshWebhooks(): void
    {
        $this->resetConnections();
        $connection = $this->service(ConnectionResolver::class)->get($this->connectionId, Context::createDefaultContext());
        static::assertNotNull($connection);
        $this->service(WebhookRegistrar::class)->refresh($this->service(ConnectionClientProvider::class)->forConnection($this->connectionId), $connection);
    }

    /**
     * @return array<mixed> the only webhook of the connection
     */
    private function ourWebhook(): array
    {
        $ours = $this->ourWebhooks();
        static::assertCount(1, $ours);

        return self::arr(reset($ours));
    }

    /**
     * @return array<mixed>
     */
    private static function arr(mixed $value): array
    {
        static::assertIsArray($value);

        return $value;
    }

    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return array<int, array<mixed>>
     */
    private function ourWebhooks(): array
    {
        return array_filter($this->activeCampaign->webhooks, fn (array $webhook): bool => str_contains(self::text($webhook['url'] ?? null), '/webhook/' . $this->connectionId . '/'));
    }

    private function command(string $name): CommandTester
    {
        $application = new Application(KernelLifecycleManager::getKernel());

        return new CommandTester($application->find($name));
    }

    private function uninstallContext(bool $keepUserData): UninstallContext
    {
        $plugins = static::getContainer()->get(KernelPluginCollection::class);
        static::assertInstanceOf(KernelPluginCollection::class, $plugins);
        $plugin = $plugins->get(MvxActiveCampaign::class);
        static::assertInstanceOf(MvxActiveCampaign::class, $plugin);

        return new UninstallContext($plugin, Context::createDefaultContext(), '6.7.0.0', '0.14.0', $this->createStub(MigrationCollection::class), $keepUserData);
    }

    /**
     * @return list<string> "METHOD path" of the requests since the last runQueue()
     */
    private function calls(): array
    {
        return array_map(static fn (array $request): string => $request['method'] . ' ' . $request['path'], $this->activeCampaign->requests);
    }

    private function state(SyncEntity $entity, string $entityId): ?SyncStateRecord
    {
        return $this->store()->find(new SyncStateKey($entity, $entityId, $this->connectionId, RemoteType::Contact));
    }

    private function inboxRows(): int
    {
        return $this->countRows('SELECT COUNT(*) FROM `activecampaign_webhook_event`');
    }

    private function recipientStatus(string $id): mixed
    {
        return $this->db()->fetchOne('SELECT `status` FROM `newsletter_recipient` WHERE `id` = ?', [Uuid::fromHexToBytes($id)]);
    }

    private function newRecipient(string $email, string $status): string
    {
        $id = Uuid::randomHex();
        $this->repo('newsletter_recipient')->create([[
            'id' => $id,
            'email' => $email,
            'status' => $status,
            'hash' => Uuid::randomHex(),
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'languageId' => Defaults::LANGUAGE_SYSTEM,
        ]], Context::createDefaultContext());

        return $id;
    }

    private function customerEmail(string $customerId): string
    {
        return 'ac-' . $customerId . '@example.com';
    }

    /**
     * @param array<string, mixed> $conditions
     */
    private function addListMapping(string $listId, string $audience, array $conditions): void
    {
        $this->repo('activecampaign_list_mapping')->create([[
            'connectionId' => $this->connectionId,
            'audience' => $audience,
            'listId' => $listId,
        ] + $conditions], Context::createDefaultContext());
        $this->service(ListMappingResolver::class)->reset();
    }

    private function addFieldMapping(string $target, string $sourceType, string $sourcePath, string $direction): void
    {
        $this->repo('activecampaign_field_mapping')->create([[
            'connectionId' => $this->connectionId,
            'targetObject' => 'contact',
            'targetField' => $target,
            'targetFieldType' => str_starts_with($target, 'field:') ? 'text' : null,
            'sourceType' => $sourceType,
            'sourcePath' => $sourcePath,
            'direction' => $direction,
            'active' => true,
            'position' => 0,
        ]], Context::createDefaultContext());
        $this->service(FieldMappingProvider::class)->reset();
    }

    private function setConnectionColumn(string $column, string $value): void
    {
        $this->db()->executeStatement(
            'UPDATE `activecampaign_connection` SET `' . $column . '` = ? WHERE `id` = ?',
            [$value, Uuid::fromHexToBytes($this->connectionId)],
        );
        $this->service(ContactSettingsProvider::class)->reset();
        $this->service(ListMappingResolver::class)->reset();
        $this->resetConnections();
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

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function handler(string $class): object
    {
        return $this->service($class);
    }
}
