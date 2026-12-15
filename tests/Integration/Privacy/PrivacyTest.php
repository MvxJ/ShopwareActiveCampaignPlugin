<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Privacy;

use Doctrine\DBAL\ArrayParameterType;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Contact\Delete\DeleteContactHandler;
use Mvx\ActiveCampaign\Contact\Delete\DeleteContactMessage;
use Mvx\ActiveCampaign\Contact\Settings\ContactSettingsProvider;
use Mvx\ActiveCampaign\Ecom\Cart\SyncCartHandler;
use Mvx\ActiveCampaign\Ecom\Cart\SyncCartMessage;
use Mvx\ActiveCampaign\Ecom\Delete\DeleteEcomRecordHandler;
use Mvx\ActiveCampaign\Ecom\Delete\DeleteEcomRecordMessage;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStore;
use Mvx\ActiveCampaign\Lifecycle\Uninstall\PluginTables;
use Mvx\ActiveCampaign\Privacy\Erasure\AnonymizeRemoteDataHandler;
use Mvx\ActiveCampaign\Privacy\Erasure\AnonymizeRemoteDataMessage;
use Mvx\ActiveCampaign\Privacy\Erasure\CustomerEraser;
use Mvx\ActiveCampaign\Privacy\Erasure\CustomerOrderCollector;
use Mvx\ActiveCampaign\Privacy\Erasure\EmailHasher;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureGuard;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataExporter;
use Mvx\ActiveCampaign\Privacy\NoPersonalData;
use Mvx\ActiveCampaign\Privacy\Retention\RemoteContactPruner;
use Mvx\ActiveCampaign\Privacy\Retention\SyncErrorPruner;
use Mvx\ActiveCampaign\Sync\Engine\SyncRecordsHandler;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\Task\SyncPruneTaskHandler;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Connection\FakeActiveCampaign;
use Mvx\ActiveCampaign\Tests\Integration\Ecom\EcomTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use Mvx\ActiveCampaign\Tracking\Consent\ContextTrackingConsent;
use Mvx\ActiveCampaign\Tracking\Consent\TrackingConsentInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\SalesChannelApiTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Privacy against a fake ActiveCampaign: the delete modes of a deleted customer (delete, anonymize,
 * keep), "forget me" over every plugin table with the erasure list that keeps later syncs out, the
 * export, the retention cleanup, log masking, the headless consent route and data minimisation.
 */
#[CoversClass(CustomerEraser::class)]
#[CoversClass(CustomerOrderCollector::class)]
#[CoversClass(ErasureGuard::class)]
#[CoversClass(AnonymizeRemoteDataHandler::class)]
#[CoversClass(SubjectDataExporter::class)]
#[CoversClass(SyncPruneTaskHandler::class)]
#[CoversClass(ContextTrackingConsent::class)]
final class PrivacyTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use EcomTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SalesChannelApiTestBehaviour;
    use SyncTestBehaviour;

    protected function setUp(): void
    {
        $this->setUpEcom();
        $config = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $config);
        $config->set(Module::Contacts->configKey(), true);
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'deepData' => true, 'abandonedCart' => true]);
        $this->setConnectionColumn('sync_guests', 1);
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testDeleteModeDeletesContactEcomCustomerAndOrdersAndListsTheAddress(): void
    {
        $order = $this->syncedOrder();
        $contactId = $this->remoteId(SyncEntity::Customer, $order['customerId'], RemoteType::Contact);
        $ecomCustomerId = $this->remoteId(SyncEntity::Customer, $order['customerId'], RemoteType::EcomCustomer);
        $ecomOrderId = $this->remoteId(SyncEntity::Order, $order['orderId'], RemoteType::EcomOrder);

        $this->repo('customer')->delete([['id' => $order['customerId']]], Context::createDefaultContext());
        $this->runAll();

        $calls = $this->calls();
        sort($calls);
        static::assertSame(['DELETE contacts/' . $contactId, 'DELETE ecomCustomers/' . $ecomCustomerId, 'DELETE ecomOrders/' . $ecomOrderId], $calls);
        static::assertSame(1, $this->erasureRows($order['email']), 'the address is on the erasure list');
        static::assertSame(['customer_delete'], $this->db()->fetchFirstColumn('SELECT `source` FROM `activecampaign_erasure` WHERE `email_hash` = ?', [$this->hasher()->hash($order['email'])]));

        // the order stays in Shopware; a later change never re-creates anything
        $this->repo('order')->update([['id' => $order['orderId'], 'customerComment' => 'later']], Context::createDefaultContext());
        $this->runAll();
        static::assertSame([], $this->calls());
    }

    public function testAnonymizeModeAnonymisesContactAndEcomCustomerAndKeepsOrders(): void
    {
        $this->setConnectionColumn('contact_delete_mode', 'anonymize');
        $this->contactSettings()->reset();
        $order = $this->syncedOrder();
        $contactId = $this->remoteId(SyncEntity::Customer, $order['customerId'], RemoteType::Contact);
        $ecomCustomerId = $this->remoteId(SyncEntity::Customer, $order['customerId'], RemoteType::EcomCustomer);

        $this->repo('customer')->delete([['id' => $order['customerId']]], Context::createDefaultContext());
        $this->runAll();

        static::assertNotContains('DELETE contacts/' . $contactId, $this->calls());
        static::assertSame([], array_values(array_filter($this->calls(), static fn (string $call): bool => str_starts_with($call, 'DELETE ecomOrders'))), 'orders stay for the statistics');
        $contact = $this->bodyOf('PUT contacts/' . $contactId);
        static::assertIsString($contact['email'] ?? null);
        static::assertMatchesRegularExpression('/^erased-[0-9a-f]{16}@anonymized\.invalid$/', $contact['email']);
        static::assertSame(['', '', ''], [$contact['firstName'] ?? null, $contact['lastName'] ?? null, $contact['phone'] ?? null]);
        static::assertSame($contact['email'], $this->bodyOf('PUT ecomCustomers/' . $ecomCustomerId)['email'], 'one placeholder for contact and e-commerce customer');
        static::assertSame('0', $this->bodyOf('PUT ecomCustomers/' . $ecomCustomerId)['acceptsMarketing']);
        static::assertSame($contact['email'], $this->activeCampaign->contacts[(int) $contactId] ?? null);
        static::assertSame(1, $this->erasureRows($order['email']));
    }

    public function testRejectedPlaceholderDeletesTheContactInstead(): void
    {
        $this->setConnectionColumn('contact_delete_mode', 'anonymize');
        $this->contactSettings()->reset();
        $order = $this->syncedOrder();
        $contactId = $this->remoteId(SyncEntity::Customer, $order['customerId'], RemoteType::Contact);
        $this->activeCampaign->override('PUT', 'contacts/' . $contactId, FakeActiveCampaign::json(['errors' => [['title' => 'Invalid email']]], 422));

        $this->repo('customer')->delete([['id' => $order['customerId']]], Context::createDefaultContext());
        $this->runAll();

        static::assertContains('DELETE contacts/' . $contactId, $this->calls());
    }

    public function testKeepModeLeavesTheContact(): void
    {
        $this->setConnectionColumn('contact_delete_mode', 'keep');
        $this->contactSettings()->reset();
        $order = $this->syncedOrder();

        $this->repo('customer')->delete([['id' => $order['customerId']]], Context::createDefaultContext());
        $this->runAll();

        static::assertSame([], array_values(array_filter($this->calls(), static fn (string $call): bool => str_starts_with($call, 'DELETE contacts') || str_starts_with($call, 'DELETE ecomOrders') || str_starts_with($call, 'PUT contacts'))));
        static::assertSame(0, $this->erasureRows($order['email']));
    }

    public function testForgetMeErasesEveryPluginTableAndLaterSyncsSkipTheAddress(): void
    {
        $order = $this->syncedOrder();
        $customerId = $order['customerId'];
        $email = $order['email'];
        $contactId = $this->remoteId(SyncEntity::Customer, $customerId, RemoteType::Contact);
        $ecomOrderId = $this->remoteId(SyncEntity::Order, $order['orderId'], RemoteType::EcomOrder);
        $this->insertPersonalRows($customerId, $email, $order['orderId']);

        $result = $this->json('POST', '/api/_action/mvx-active-campaign/privacy/erase', ['customerId' => $customerId, 'mode' => 'delete']);
        static::assertSame('delete', $result['mode']);
        $this->runAll();
        $calls = $this->calls();
        static::assertContains('DELETE contacts/' . $contactId, $calls);
        static::assertContains('DELETE ecomOrders/' . $ecomOrderId, $calls);

        $subjectIds = [Uuid::fromHexToBytes($customerId), Uuid::fromHexToBytes($order['orderId'])];
        foreach (PluginTables::ALL as $table) {
            if (\in_array($table, [...NoPersonalData::TABLES, ...NoPersonalData::KEPT_FOR_ERASURE, 'activecampaign_form_submission'], true)) {
                continue;
            }
            static::assertSame(0, $this->personalRows($table, $email, $subjectIds), $table . ' still holds data of the person');
        }
        $submission = $this->db()->fetchAssociative('SELECT `email`, `payload`, `ip_hash`, `email_hash`, `consent_text` FROM `activecampaign_form_submission` WHERE `email_hash` = ?', [$this->hasher()->hash($email)]);
        static::assertSame(['email' => null, 'payload' => null, 'ip_hash' => null, 'email_hash' => $this->hasher()->hash($email), 'consent_text' => 'I agree'], $submission, 'reduced consent proof');
        static::assertSame(1, $this->erasureRows($email));
        static::assertSame(1, $this->countRows('SELECT COUNT(*) FROM `customer` WHERE `id` = ?', [Uuid::fromHexToBytes($customerId)]), 'the customer stays in Shopware');

        // later changes of the customer and the order are skipped
        $this->repo('customer')->update([['id' => $customerId, 'lastName' => 'Changed']], Context::createDefaultContext());
        $this->repo('order')->update([['id' => $order['orderId'], 'customerComment' => 'later']], Context::createDefaultContext());
        $this->runAll();
        static::assertSame([], $this->calls(), 'never re-created');
        static::assertNull($this->state(SyncEntity::Customer, $customerId, RemoteType::Contact), 'skipped (erased), no state is kept');

        // a new newsletter consent after the erasure starts a new relationship
        $this->repo('newsletter_recipient')->create([[
            'email' => $email, 'status' => 'direct', 'salesChannelId' => TestDefaults::SALES_CHANNEL, 'languageId' => Defaults::LANGUAGE_SYSTEM, 'hash' => Uuid::randomHex(),
            'confirmedAt' => (new \DateTimeImmutable('+1 second'))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ]], Context::createDefaultContext());
        $this->runAll();
        static::assertContains('POST contact/sync', $this->calls());
    }

    public function testExportContainsConsentsLocalAndPartialRemoteData(): void
    {
        $order = $this->syncedOrder();
        $this->insertPersonalRows($order['customerId'], $order['email'], $order['orderId']);
        $contactId = $this->remoteId(SyncEntity::Customer, $order['customerId'], RemoteType::Contact);
        $this->activeCampaign->override('GET', 'contacts/' . $contactId, FakeActiveCampaign::json(['message' => 'down'], 500));

        $export = $this->json('GET', '/api/_action/mvx-active-campaign/privacy/export?customerId=' . $order['customerId']);

        static::assertSame(1, $export['formatVersion']);
        static::assertSame([$order['email']], self::at($export, 'subject', 'emails'));
        static::assertIsArray(self::at($export, 'consents', 'newsletter'));
        static::assertFalse(self::at($export, 'consents', 'tracking', 'stored'));
        foreach (['syncStates', 'remoteContacts', 'eventTags', 'carts', 'formSubmissions', 'webhookEvents', 'logEntries', 'erasures', 'listPreferences'] as $key) {
            static::assertIsArray(self::at($export, 'local', $key), $key);
        }
        static::assertNotEmpty(self::at($export, 'local', 'syncStates'));
        static::assertArrayNotHasKey('payloadHash', (array) self::at($export, 'local', 'syncStates', 0));
        static::assertSame('I agree', self::at($export, 'local', 'formSubmissions', 0, 'consentText'));
        static::assertSame(['11', 'subscribed', 'Offers'], [self::at($export, 'local', 'listPreferences', 0, 'listId'), self::at($export, 'local', 'listPreferences', 0, 'status'), self::at($export, 'local', 'listPreferences', 0, 'consentText')]);
        static::assertSame('http_500', self::at($export, 'remote', 0, 'error'), 'remote part is partial on API errors');

        $overview = $this->json('GET', '/api/_action/mvx-active-campaign/privacy/overview?customerId=' . $order['customerId']);
        static::assertSame([$order['email']], $overview['emails']);
        static::assertGreaterThan(0, self::at($overview, 'counts', 'syncStates'));

        // the privacy routes need the additional permission
        $this->resetBrowser();
        $viewer = $this->getBrowser(true, [], ['activecampaign.viewer', 'customer:read', 'activecampaign_sync_state:read']);
        $viewer->request('GET', '/api/_action/mvx-active-campaign/privacy/export?customerId=' . $order['customerId']);
        static::assertSame(403, $viewer->getResponse()->getStatusCode());
        $this->resetBrowser();
        $privacy = $this->getBrowser(true, [], ['activecampaign_privacy.manage', 'mvx_active_campaign:privacy', 'customer:read']);
        $privacy->request('GET', '/api/_action/mvx-active-campaign/privacy/overview?customerId=' . $order['customerId']);
        static::assertSame(200, $privacy->getResponse()->getStatusCode(), (string) $privacy->getResponse()->getContent());
    }

    public function testRetentionTaskRemovesOldRowsAndBlanksOldErrors(): void
    {
        $config = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $config);
        $config->set(ConfigKey::LOG_RETENTION_DAYS, 10);
        $config->set(ConfigKey::WEBHOOK_RETENTION_DAYS, 10);
        $customerId = $this->newCustomerId();
        $this->runAll();
        $connection = Uuid::fromHexToBytes($this->connectionId);
        $old = self::utc('-200 days');

        $this->db()->executeStatement('INSERT INTO `activecampaign_log` (`id`, `level`, `category`, `message`, `created_at`) VALUES (?, \'error\', \'sync\', \'old\', ?), (?, \'error\', \'sync\', \'new\', ?)', [Uuid::randomBytes(), self::utc('-11 days'), Uuid::randomBytes(), self::utc('-9 days')]);
        $this->db()->executeStatement('INSERT INTO `activecampaign_webhook_event` (`id`, `connection_id`, `dedupe_hash`, `type`, `payload`, `status`, `received_at`) VALUES (?, ?, ?, \'subscribe\', \'{}\', \'failed\', ?), (?, ?, ?, \'subscribe\', \'{}\', \'failed\', ?)', [Uuid::randomBytes(), $connection, hash('sha256', 'a'), self::utc('-11 days'), Uuid::randomBytes(), $connection, hash('sha256', 'b'), self::utc('-9 days')]);
        $this->db()->executeStatement('INSERT INTO `activecampaign_remote_contact` (`id`, `connection_id`, `remote_id`, `email`, `last_event_at`, `created_at`) VALUES (?, ?, \'801\', \'old@example.com\', ?, ?), (?, ?, \'802\', \'new@example.com\', ?, ?)', [Uuid::randomBytes(), $connection, $old, $old, Uuid::randomBytes(), $connection, self::utc('-1 day'), $old]);
        $this->db()->executeStatement('UPDATE `activecampaign_sync_state` SET `status` = \'failed\', `last_error_code` = \'http_422\', `last_error` = \'Email x@example.com invalid\', `updated_at` = ? WHERE `customer_id` = ?', [$old, Uuid::fromHexToBytes($customerId)]);

        $handler = static::getContainer()->get(SyncPruneTaskHandler::class);
        static::assertInstanceOf(SyncPruneTaskHandler::class, $handler);
        $handler->run();

        static::assertSame(['new'], $this->db()->fetchFirstColumn('SELECT `message` FROM `activecampaign_log` WHERE `message` IN (\'old\', \'new\')'));
        static::assertSame([hash('sha256', 'b')], $this->db()->fetchFirstColumn('SELECT `dedupe_hash` FROM `activecampaign_webhook_event` WHERE `connection_id` = ?', [$connection]));
        static::assertSame(['802'], $this->db()->fetchFirstColumn('SELECT `remote_id` FROM `activecampaign_remote_contact` WHERE `connection_id` = ?', [$connection]));
        static::assertSame([['last_error_code' => 'http_422', 'last_error' => null]], $this->db()->fetchAllAssociative('SELECT `last_error_code`, `last_error` FROM `activecampaign_sync_state` WHERE `customer_id` = ? AND `remote_type` = \'contact\'', [Uuid::fromHexToBytes($customerId)]));
        static::assertInstanceOf(RemoteContactPruner::class, static::getContainer()->get(RemoteContactPruner::class));
        static::assertInstanceOf(SyncErrorPruner::class, static::getContainer()->get(SyncErrorPruner::class));
    }

    public function testEveryLogRecordOfTheChannelIsMasked(): void
    {
        $logger = static::getContainer()->get('monolog.logger.activecampaign');
        static::assertInstanceOf(Logger::class, $logger);
        $handler = new TestHandler();
        $logger->pushHandler($handler);
        try {
            $logger->warning('Contact anna@example.com failed: {message}', ['message' => 'phone +48 600 123 456 rejected', 'firstName' => 'Anna']);
        } finally {
            $logger->popHandler();
        }

        $record = $handler->getRecords()[0];
        static::assertSame('Contact a***@e***.com failed: {message}', $record->message);
        static::assertSame('phone *********56 rejected', $record->context['message']);
        static::assertSame('***', $record->context['firstName']);
    }

    public function testHeadlessConsentIsStoredInTheContextToken(): void
    {
        $browser = $this->createCustomSalesChannelBrowser(['id' => Uuid::randomHex()]);
        $browser->jsonRequest('GET', '/store-api/mvx-active-campaign/tracking-consent');
        static::assertSame(200, $browser->getResponse()->getStatusCode(), (string) $browser->getResponse()->getContent());
        $token = $browser->getResponse()->headers->get(PlatformRequest::HEADER_CONTEXT_TOKEN);
        static::assertIsString($token);
        static::assertFalse(self::decode((string) $browser->getResponse()->getContent())['granted'] ?? null);

        $browser->setServerParameter('HTTP_SW_CONTEXT_TOKEN', $token);
        $browser->jsonRequest('POST', '/store-api/mvx-active-campaign/tracking-consent', ['granted' => 'yes']);
        static::assertSame(400, $browser->getResponse()->getStatusCode());
        $browser->jsonRequest('POST', '/store-api/mvx-active-campaign/tracking-consent', ['granted' => true]);
        static::assertSame(200, $browser->getResponse()->getStatusCode(), (string) $browser->getResponse()->getContent());
        $browser->jsonRequest('GET', '/store-api/mvx-active-campaign/tracking-consent');
        static::assertTrue(self::decode((string) $browser->getResponse()->getContent())['granted'] ?? null);

        // a Store API request with this token counts as consent for server-side events, another token does not
        $salesChannelId = $this->salesChannelIdOfToken($token);
        static::assertTrue($this->consentFor($token, $salesChannelId));
        static::assertFalse($this->consentFor(Uuid::randomHex(), $salesChannelId));
    }

    public function testDataMinimisationLeavesOutNamesAndPhone(): void
    {
        $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `personal_data` = ? WHERE `id` = ?', ['{"names": false, "phone": false, "identifyVisitors": false}', Uuid::fromHexToBytes($this->connectionId)]);
        $this->contactSettings()->reset();
        $this->resetConnections();

        $this->newCustomerId();
        $this->runAll();

        $contact = $this->bodyOf('POST contact/sync');
        static::assertArrayHasKey('email', $contact);
        static::assertArrayNotHasKey('firstName', $contact);
        static::assertArrayNotHasKey('lastName', $contact);
        static::assertArrayNotHasKey('phone', $contact);
    }

    /**
     * A guest order (contact, e-commerce customer and order synced).
     *
     * @return array{orderId: string, customerId: string, email: string}
     */
    private function syncedOrder(): array
    {
        $order = $this->placeOrder([$this->newCatalogProduct('ac-privacy-' . substr(Uuid::randomHex(), 0, 6))]);
        $this->runAll();
        static::assertNotNull($this->state(SyncEntity::Customer, $order['customerId'], RemoteType::Contact)?->remoteId, 'contact synced');
        static::assertNotNull($this->state(SyncEntity::Order, $order['orderId'], RemoteType::EcomOrder)?->remoteId, 'order synced');

        return ['orderId' => $order['orderId'], 'customerId' => $order['customerId'], 'email' => $order['email']];
    }

    private function remoteId(SyncEntity $entity, string $entityId, RemoteType $remoteType): string
    {
        $remoteId = $this->state($entity, $entityId, $remoteType)?->remoteId;
        static::assertIsString($remoteId);

        return $remoteId;
    }

    private function insertPersonalRows(string $customerId, string $email, string $orderId): void
    {
        $connection = Uuid::fromHexToBytes($this->connectionId);
        $customer = Uuid::fromHexToBytes($customerId);
        $now = self::utc('now');
        $this->db()->executeStatement('INSERT INTO `activecampaign_remote_contact` (`id`, `connection_id`, `remote_id`, `email`, `customer_id`, `list_statuses`, `created_at`) VALUES (?, ?, \'901\', ?, ?, \'{"4": {"status": "active"}}\', ?)', [Uuid::randomBytes(), $connection, $email, $customer, $now]);
        $this->db()->executeStatement('INSERT IGNORE INTO `activecampaign_contact_event_tag` (`connection_id`, `entity_name`, `entity_id`, `tag_key`, `customer_id`, `occurred_at`) VALUES (?, \'customer\', ?, \'first_order\', ?, ?)', [$connection, $customer, $customer, $now]);
        $this->db()->executeStatement('INSERT INTO `activecampaign_webhook_event` (`id`, `connection_id`, `dedupe_hash`, `type`, `payload`, `status`, `received_at`) VALUES (?, ?, ?, \'subscribe\', ?, \'processed\', ?)', [Uuid::randomBytes(), $connection, hash('sha256', $email), json_encode(['contact' => ['email' => strtoupper($email)]]), $now]);
        $this->db()->executeStatement('INSERT INTO `activecampaign_log` (`id`, `connection_id`, `level`, `category`, `message`, `entity_name`, `entity_id`, `created_at`) VALUES (?, ?, \'error\', \'sync\', \'failed\', \'order\', ?, ?)', [Uuid::randomBytes(), $connection, Uuid::fromHexToBytes($orderId), $now]);
        $this->db()->executeStatement(
            'INSERT INTO `activecampaign_form_submission` (`id`, `connection_id`, `sales_channel_id`, `source`, `email`, `email_hash`, `payload`, `consent_given`, `consent_text`, `status`, `ip_hash`, `created_at`) VALUES (?, ?, ?, \'form\', ?, ?, \'{"firstName": "Noe"}\', 1, \'I agree\', \'queued\', \'iphash\', ?)',
            [Uuid::randomBytes(), $connection, Uuid::fromHexToBytes(TestDefaults::SALES_CHANNEL), $email, SubmissionStore::emailHash($email), $now],
        );
        $this->db()->executeStatement(
            'INSERT INTO `activecampaign_list_preference` (`id`, `connection_id`, `sales_channel_id`, `email`, `customer_id`, `list_id`, `status`, `source`, `consent_text`, `created_at`) VALUES (?, ?, ?, ?, ?, \'11\', \'subscribed\', \'account\', \'Offers\', ?)',
            [Uuid::randomBytes(), $connection, Uuid::fromHexToBytes(TestDefaults::SALES_CHANNEL), $email, $customer, $now],
        );
        $this->db()->executeStatement(
            'INSERT INTO `activecampaign_cart` (`id`, `connection_id`, `sales_channel_id`, `language_id`, `currency_id`, `customer_id`, `context_token`, `snapshot`, `snapshot_hash`, `status`, `last_change_at`, `created_at`) VALUES (?, ?, ?, ?, ?, ?, ?, \'{}\', ?, \'expired\', ?, ?)',
            [Uuid::randomBytes(), $connection, Uuid::fromHexToBytes(TestDefaults::SALES_CHANNEL), Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM), Uuid::fromHexToBytes(Defaults::CURRENCY), $customer, Uuid::randomHex(), hash('sha256', 'cart'), $now, $now],
        );
    }

    /**
     * @param list<string> $ids binary ids of the person's records
     */
    private function personalRows(string $table, string $email, array $ids): int
    {
        $columns = array_column($this->db()->fetchAllAssociative('SELECT `COLUMN_NAME` FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ?', [$table]), 'COLUMN_NAME');
        $conditions = [];
        foreach (['customer_id', 'entity_id', 'order_id', 'newsletter_recipient_id'] as $column) {
            if (\in_array($column, $columns, true)) {
                $conditions[] = '`' . $column . '` IN (:ids)';
            }
        }
        if (\in_array('email', $columns, true)) {
            $conditions[] = '`email` = :email';
        }
        if (\in_array('payload', $columns, true)) {
            $conditions[] = 'LOWER(CAST(`payload` AS CHAR)) LIKE :pattern';
        }
        if ($conditions === []) {
            return 0;
        }

        $count = $this->db()->fetchOne(
            'SELECT COUNT(*) FROM `' . $table . '` WHERE ' . implode(' OR ', $conditions),
            ['ids' => $ids, 'email' => $email, 'pattern' => '%' . $email . '%'],
            ['ids' => ArrayParameterType::BINARY],
        );
        static::assertTrue(is_numeric($count));

        return (int) $count;
    }

    private function erasureRows(string $email): int
    {
        return $this->countRows('SELECT COUNT(*) FROM `activecampaign_erasure` WHERE `connection_id` = ? AND `email_hash` = ?', [Uuid::fromHexToBytes($this->connectionId), $this->hasher()->hash($email)]);
    }

    private function hasher(): EmailHasher
    {
        return $this->service(EmailHasher::class);
    }

    private function contactSettings(): ContactSettingsProvider
    {
        return $this->service(ContactSettingsProvider::class);
    }

    private function salesChannelIdOfToken(string $token): string
    {
        $id = $this->db()->fetchOne('SELECT LOWER(HEX(`sales_channel_id`)) FROM `sales_channel_api_context` WHERE `token` = ?', [$token]);
        static::assertIsString($id);

        return $id;
    }

    private function consentFor(string $token, string $salesChannelId): bool
    {
        $factory = static::getContainer()->get(SalesChannelContextFactory::class);
        static::assertInstanceOf(AbstractSalesChannelContextFactory::class, $factory);
        $context = $factory->create($token, $salesChannelId);
        $request = new Request();
        $request->attributes->set(PlatformRequest::ATTRIBUTE_ROUTE_SCOPE, ['store-api']);
        $request->attributes->set(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_CONTEXT_OBJECT, $context);
        $stack = $this->service(RequestStack::class);
        $stack->push($request);
        try {
            return $this->service(TrackingConsentInterface::class)->isGranted();
        } finally {
            $stack->pop();
        }
    }

    /**
     * Handles every plugin message (sync, carts, deletes, anonymisation) until the queues are empty.
     */
    private function runAll(int $limit = 300): void
    {
        $this->drainCoreQueue();
        $this->activeCampaign->requests = [];
        for ($i = 0; $i < $limit; ++$i) {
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
                $message instanceof SyncCartMessage => $this->service(SyncCartHandler::class)($message),
                $message instanceof DeleteEcomRecordMessage => $this->service(DeleteEcomRecordHandler::class)($message),
                $message instanceof DeleteContactMessage => $this->service(DeleteContactHandler::class)($message),
                $message instanceof AnonymizeRemoteDataMessage => $this->service(AnonymizeRemoteDataHandler::class)($message),
                default => null,
            };
            if ($i % 20 === 19) {
                $this->drainCoreQueue();
            }
        }
        static::fail('The queue did not drain.');
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function json(string $method, string $path, array $body = []): array
    {
        $browser = $this->getBrowser();
        $browser->request($method, $path, [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body === [] ? '' : json_encode($body, \JSON_THROW_ON_ERROR));
        $content = (string) $browser->getResponse()->getContent();
        static::assertSame(200, $browser->getResponse()->getStatusCode(), $content);

        return self::decode($content);
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(string $content): array
    {
        $decoded = json_decode($content === '' ? '{}' : $content, true, 512, \JSON_THROW_ON_ERROR);
        static::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private static function at(mixed $data, string|int ...$path): mixed
    {
        foreach ($path as $key) {
            if (!\is_array($data) || !\array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }

        return $data;
    }
}
