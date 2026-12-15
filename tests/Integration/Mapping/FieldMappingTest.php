<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Mapping;

use Mvx\ActiveCampaign\Admin\Controller\FieldMappingController;
use Mvx\ActiveCampaign\Contact\Field\ContactPayloadPreview;
use Mvx\ActiveCampaign\Contact\Field\MappedFieldValueContributor;
use Mvx\ActiveCampaign\Contact\Source\ContactRecordLoader;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignContactIndexer;
use Mvx\ActiveCampaign\Mapping\Field\Defaults\CreateDefaultFieldMappingsHandler;
use Mvx\ActiveCampaign\Mapping\Field\Defaults\CreateDefaultFieldMappingsMessage;
use Mvx\ActiveCampaign\Mapping\Field\Defaults\DefaultFieldMapping;
use Mvx\ActiveCampaign\Mapping\Field\Defaults\DefaultFieldMappingCreator;
use Mvx\ActiveCampaign\Mapping\Field\FieldMappingChangeListener;
use Mvx\ActiveCampaign\Mapping\Field\Remote\FieldMetadataRefresher;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldCreator;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldStore;
use Mvx\ActiveCampaign\Mapping\Field\Source\ContactSourceLoader;
use Mvx\ActiveCampaign\Sync\Engine\BulkImportStatusHandler;
use Mvx\ActiveCampaign\Sync\Engine\BulkSyncHandler;
use Mvx\ActiveCampaign\Sync\Engine\SyncRecordsHandler;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkImportStatusMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkSyncMessage;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\TestPayloadBuilder;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acceptance criteria of the field mapping against a fake ActiveCampaign: fields created from the
 * administration (no duplicates), the preview equals the sent payload, Shopware custom field types
 * map to the right ActiveCampaign formats (live and bulk), mapping changes prompt a resync, hashes
 * are stable across metadata refreshes and the default mappings are created once.
 */
#[CoversClass(FieldMappingController::class)]
#[CoversClass(MappedFieldValueContributor::class)]
#[CoversClass(ContactSourceLoader::class)]
#[CoversClass(ContactPayloadPreview::class)]
#[CoversClass(RemoteFieldCreator::class)]
#[CoversClass(FieldMetadataRefresher::class)]
#[CoversClass(DefaultFieldMappingCreator::class)]
#[CoversClass(FieldMappingChangeListener::class)]
final class FieldMappingTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    /** @var array<string, int> */
    private array $handled = [];

    protected function setUp(): void
    {
        $this->setUpIndexing([TestDefaults::SALES_CHANNEL], false);
        TestPayloadBuilder::reset(false);
        $this->handled = [];
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testMarketerCreatesAFieldAndAMappingWithoutDuplicates(): void
    {
        $field = $this->api('POST', 'fields', [
            'title' => 'Loyalty tier',
            'type' => 'dropdown',
            'options' => [['value' => 'gold', 'label' => 'Gold'], ['value' => 'silver', 'label' => 'Silver']],
            'listIds' => [5],
        ]);
        static::assertTrue($field['created']);
        $fieldId = self::arr($field['field'])['id'];
        static::assertIsInt($fieldId);
        static::assertSame('LOYALTY_TIER', self::arr($field['field'])['perstag']);
        static::assertSame(['GET fields', 'POST fields', 'POST fieldOption/bulk', 'POST fieldRels'], $this->calls());
        static::assertSame(['gold' => 'Gold', 'silver' => 'Silver'], $this->activeCampaign->fields[$fieldId]['options']);
        static::assertSame([5], $this->activeCampaign->fields[$fieldId]['lists']);

        $this->activeCampaign->requests = [];
        $again = $this->api('POST', 'fields', ['title' => 'Loyalty tier', 'type' => 'dropdown']);
        static::assertFalse($again['created']);
        static::assertSame($fieldId, self::arr($again['field'])['id']);
        static::assertSame([], $this->calls(), 'found in the cache: no request at all');
        static::assertCount(1, $this->activeCampaign->fields);

        $this->createCustomFields();
        $this->map('field:' . $fieldId, 'dropdown', 'custom_field', 'customer.customFields.mvx_tier');
        $customerId = $this->newCustomerId();
        $this->updateCustomer($customerId, ['customFields' => ['mvx_tier' => 'gold']]);
        $this->runQueue();

        static::assertSame([['field' => (string) $fieldId, 'value' => 'gold']], $this->syncedFieldValues());
    }

    public function testPreviewShowsExactlyThePayloadThatIsSent(): void
    {
        $this->map('field:71', 'text', 'context', 'context.salesChannelName', [['type' => 'uppercase']]);
        $this->map('field:72', 'number', 'aggregate', 'aggregate.orderCount');
        $this->map('field:73', 'text', 'field', 'billingAddress.city');
        $customerId = $this->newCustomerId();

        $preview = $this->api('POST', 'preview', ['customerId' => $customerId]);
        static::assertTrue($preview['wouldBeSent']);
        $this->runQueue();
        static::assertSame(self::arr($preview['request']), $this->body($this->indexOf('contact/sync')));
        static::assertSame(
            [['field' => '71', 'value' => mb_strtoupper($this->channelName())], ['field' => '72', 'value' => '0'], ['field' => '73', 'value' => 'Schöppingen']],
            $this->syncedFieldValues(),
        );
        static::assertContains(['code' => 'unknown_field', 'field' => 71, 'value' => mb_strtoupper($this->channelName())], self::arr($preview['warnings']));

        $after = $this->api('POST', 'preview', ['customerId' => $customerId]);
        static::assertFalse($after['wouldBeSent']);
        static::assertSame($preview['hash'], $after['hash']);

        // newsletter recipients: context values, no customer values
        $recipientId = $this->newRecipient('preview-' . Uuid::randomHex() . '@example.com');
        $recipient = $this->api('POST', 'preview', ['newsletterRecipientId' => $recipientId]);
        $this->runQueue();
        static::assertSame(self::arr($recipient['request']), $this->body($this->indexOf('contact/sync')));
        static::assertSame([['field' => '71', 'value' => mb_strtoupper($this->channelName())]], $this->syncedFieldValues());
    }

    public function testShopwareCustomFieldTypesMapToActiveCampaignTypesLiveAndInBulk(): void
    {
        $this->createCustomFields();
        $this->map('field:81', 'dropdown', 'custom_field', 'customer.customFields.mvx_tier');
        $this->map('field:82', 'multiselect', 'custom_field', 'customer.customFields.mvx_interests');
        $this->map('field:83', 'date', 'custom_field', 'customer.customFields.mvx_anniversary');
        $this->map('field:84', 'datetime', 'custom_field', 'customer.customFields.mvx_last_call');
        $this->map('field:85', 'checkbox', 'custom_field', 'customer.customFields.mvx_vip');
        $this->map('field:86', 'radio', 'custom_field', 'customer.customFields.mvx_vip');
        $this->map('field:87', 'text', 'field', 'customer.birthday');
        $expected = [
            ['field' => '81', 'value' => 'silver'],
            ['field' => '82', 'value' => '||books||music||'],
            ['field' => '83', 'value' => '2020-05-17'],
            ['field' => '84', 'value' => '2026-11-02T08:15:00+00:00'],
            ['field' => '85', 'value' => '||Yes||'],
            ['field' => '86', 'value' => 'Yes'],
            ['field' => '87', 'value' => '1990-02-03'],
        ];

        $customerId = $this->newCustomerId();
        $this->updateCustomer($customerId, ['birthday' => '1990-02-03', 'customFields' => [
            'mvx_tier' => 'silver',
            'mvx_interests' => ['books', 'music'],
            'mvx_anniversary' => '2020-05-17T00:00:00+00:00',
            'mvx_last_call' => '2026-11-02T09:15:00+01:00',
            'mvx_vip' => true,
        ]]);
        $this->runQueue();
        static::assertSame($expected, $this->syncedFieldValues());

        // historical import: the same values in bulk_import
        $this->db()->executeStatement('DELETE FROM `activecampaign_sync_state`');
        $this->resetIndexing();
        $this->registry()->index(false, [], [ActiveCampaignContactIndexer::NAME]);
        $this->runQueue(500);
        $bulkFields = null;
        foreach ($this->activeCampaign->requests as $request) {
            foreach (self::arr(self::decode($request['body'])['contacts'] ?? []) as $contact) {
                if (\is_array($contact) && ($contact['email'] ?? null) === 'ac-' . $customerId . '@example.com') {
                    $bulkFields = $contact['fields'] ?? null;
                }
            }
        }
        static::assertSame(
            array_map(static fn (array $value): array => ['id' => (int) $value['field'], 'value' => $value['value']], $expected),
            $bulkFields,
        );
    }

    public function testMappingChangePromptsAResyncThatSendsOnlyChangedContacts(): void
    {
        $this->createCustomFields();
        $withValue = $this->newCustomerId();
        $this->updateCustomer($withValue, ['customFields' => ['mvx_tier' => 'gold']]);
        $withoutValue = $this->newCustomerId();
        $this->runQueue();
        static::assertNull($this->changedAt());

        $mappingId = $this->map('field:91', 'text', 'custom_field', 'customer.customFields.mvx_tier');
        static::assertNotNull($this->changedAt(), 'a mapping write sets the prompt');
        $this->runQueue();
        static::assertSame([], $this->calls(), 'without a resync nothing is sent');

        $this->api('POST', 'resync');
        static::assertNull($this->changedAt(), 'the resync clears the prompt');
        $this->runQueue(500);
        static::assertSame(['POST import/bulk_import', 'GET import/info'], $this->calls(), 'only the contact whose payload changed');
        $contacts = self::arr(self::decode($this->activeCampaign->requests[0]['body'])['contacts'] ?? null);
        static::assertCount(1, $contacts);
        static::assertSame('ac-' . $withValue . '@example.com', self::arr($contacts[0])['email'] ?? null);

        // unchanged mappings: a second resync sends nothing; dismiss clears without a reindex
        $this->api('POST', 'resync');
        $this->runQueue(500);
        static::assertSame([], $this->calls());
        $this->repo('activecampaign_field_mapping')->update([['id' => $mappingId, 'transformations' => [['type' => 'lowercase']]]], Context::createDefaultContext());
        static::assertNotNull($this->changedAt());
        static::assertSame(['started' => []], $this->api('POST', 'resync', ['dismiss' => true]));
        static::assertNull($this->changedAt());
        unset($withoutValue);
    }

    public function testMetadataRefreshNeverChangesHashes(): void
    {
        $this->activeCampaign->fields[95] = ['title' => 'Tier', 'type' => 'dropdown', 'perstag' => 'TIER', 'options' => ['a' => 'A'], 'lists' => [0]];
        $this->map('field:95', 'number', 'aggregate', 'aggregate.lifetimeValue');
        $customerId = $this->newCustomerId();
        $this->runQueue();
        $hash = $this->state($customerId);
        static::assertNotNull($hash);

        $this->service(FieldMetadataRefresher::class)->refreshConnection($this->connectionId);
        $this->activeCampaign->fields[95]['options']['b'] = 'B';
        $this->api('POST', 'fields/refresh');
        static::assertSame(['a' => 'A', 'b' => 'B'], $this->service(RemoteFieldStore::class)->find($this->connectionId, 95)?->options);

        $this->processor()->process(SyncEntity::Customer, [$customerId]);
        $this->runQueue();
        static::assertSame([], $this->calls(), 'indexer and handler hashes are equal and the cache is not part of them');
        static::assertSame($hash, $this->state($customerId));
    }

    public function testSourceQueriesAreConstantPerBatch(): void
    {
        $this->map('field:96', 'text', 'field', 'customer.group');
        $this->map('field:97', 'text', 'field', 'shippingAddress.country');
        $this->map('field:98', 'number', 'aggregate', 'aggregate.orderCount');
        $this->map('field:99', 'text', 'context', 'context.storefrontUrl');
        $loader = $this->service(ContactSourceLoader::class);
        $recordLoader = $this->service(ContactRecordLoader::class);
        $paths = ['customer.group', 'shippingAddress.country', 'aggregate.orderCount', 'context.storefrontUrl'];

        $one = $recordLoader->load(SyncEntity::Customer, [$this->newCustomerId()]);
        $before = $this->queryCount();
        $values = $loader->load($one, $this->connectionId, $paths);
        $single = $this->queryCount() - $before - 1;

        $many = $recordLoader->load(SyncEntity::Customer, array_map(fn (): string => $this->newCustomerId(), range(1, 15)));
        $before = $this->queryCount();
        $loader->load($many, $this->connectionId, $paths);
        static::assertSame($single, $this->queryCount() - $before - 1);
        $first = reset($values);
        static::assertIsArray($first);
        static::assertSame('Standard customer group', $first['customer.group'] ?? null);
        static::assertSame(0, $first['aggregate.orderCount'] ?? null);
    }

    public function testDefaultMappingsAreCreatedOnceAndReusedByPerstag(): void
    {
        $messages = array_filter(
            [...$this->memoryTransport(QueueName::LIVE)->getSent()],
            static fn ($envelope): bool => $envelope->getMessage() instanceof CreateDefaultFieldMappingsMessage,
        );
        static::assertSame([], $messages, 'the setup reset the transports');

        $apiUrl = $this->connectionRow($this->connectionId)['api_url'];
        static::assertIsString($apiUrl);
        $host = (string) parse_url($apiUrl, \PHP_URL_HOST);
        $second = $this->saveConnection(['apiUrl' => 'https://' . $host, 'apiKey' => self::TOKEN, 'salesChannelIds' => []]);
        $queued = array_values(array_filter(
            array_map(static fn ($envelope): object => $envelope->getMessage(), [...$this->memoryTransport(QueueName::LIVE)->getSent()]),
            static fn (object $message): bool => $message instanceof CreateDefaultFieldMappingsMessage,
        ));
        static::assertEquals([new CreateDefaultFieldMappingsMessage($second)], $queued, 'a new connection queues its defaults');

        // a mapping of the merchant to the target of a default is kept
        $this->activeCampaign->fields[500] = ['title' => 'My number', 'type' => 'text', 'perstag' => 'SW_CUSTOMER_NUMBER', 'options' => [], 'lists' => [0]];
        $userMapping = $this->map('field:500', 'text', 'constant', 'manual');

        $handler = $this->service(CreateDefaultFieldMappingsHandler::class);
        $this->activeCampaign->requests = [];
        $handler(new CreateDefaultFieldMappingsMessage($this->connectionId));
        $total = \count(DefaultFieldMapping::all());
        static::assertSame($total - 1, $this->requestCount('fields', 'POST'), 'the existing personalization tag is reused');
        static::assertSame($total - 1, $this->countRows('SELECT COUNT(*) FROM `activecampaign_field_mapping` WHERE `connection_id` = ? AND `is_default` = 1', [Uuid::fromHexToBytes($this->connectionId)]));
        $row = $this->db()->fetchAssociative('SELECT `source_type`, `source_path` FROM `activecampaign_field_mapping` WHERE `id` = ?', [Uuid::fromHexToBytes($userMapping)]);
        static::assertSame(['source_type' => 'constant', 'source_path' => 'manual'], $row);

        $this->activeCampaign->requests = [];
        $handler(new CreateDefaultFieldMappingsMessage($this->connectionId));
        static::assertSame(['GET fields'], $this->calls(), 'idempotent');

        $this->activeCampaign->requests = [];
        $handler(new CreateDefaultFieldMappingsMessage($second));
        static::assertSame(0, $this->requestCount('fields', 'POST'), 'the second connection of the account reuses every field');
        static::assertSame($total, $this->countRows('SELECT COUNT(*) FROM `activecampaign_field_mapping` WHERE `connection_id` = ? AND `is_default` = 1', [Uuid::fromHexToBytes($second)]));

        // the defaults are sent with the contact
        $customerId = $this->newCustomerId();
        $this->runQueue();
        $values = array_column($this->syncedFieldValues(), 'value');
        static::assertContains('manual', $values, 'the merchant mapping');
        static::assertContains('0', $values, 'order count');
        static::assertContains(mb_substr($this->channelName(), 0, 255), $values);
        unset($customerId);

        $this->db()->executeStatement('DELETE FROM `activecampaign_connection` WHERE `id` = ?', [Uuid::fromHexToBytes($second)]);
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_remote_field` WHERE `connection_id` = ?', [Uuid::fromHexToBytes($second)]));
    }

    public function testQueuedDefaultsOfAConnectionDeletedMeanwhileAreSkippedNotRetried(): void
    {
        $connectionId = $this->connectionId;
        $db = $this->db();
        // the connection is deleted while the handler reads the fields from ActiveCampaign
        $body = new class(static function () use ($db, $connectionId): void {
            $db->executeStatement('DELETE FROM `activecampaign_connection` WHERE `id` = ?', [Uuid::fromHexToBytes($connectionId)]);
        }) implements \IteratorAggregate {
            public function __construct(private readonly \Closure $onRead)
            {
            }

            public function getIterator(): \Generator
            {
                ($this->onRead)();
                yield '{"fields":[],"fieldOptions":[],"fieldRels":[],"meta":{"total":"0"}}';
            }
        };
        $this->activeCampaign->override('GET', 'fields', new MockResponse($body, ['http_code' => 200, 'response_headers' => ['content-type' => 'application/json']]));
        $this->memoryTransport(QueueName::LIVE)->reset();

        $this->service(CreateDefaultFieldMappingsHandler::class)(new CreateDefaultFieldMappingsMessage($connectionId));

        static::assertFalse($this->connectionExists($connectionId));
        static::assertSame([], [...$this->memoryTransport(QueueName::LIVE)->getSent()], 'no retry is queued');
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function api(string $method, string $path, array $body = []): array
    {
        $browser = $this->getBrowser();
        $browser->request($method, '/api/_action/mvx-active-campaign/field-mapping/' . $this->connectionId . '/' . $path, [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($body, \JSON_THROW_ON_ERROR));
        static::assertSame(Response::HTTP_OK, $browser->getResponse()->getStatusCode(), (string) $browser->getResponse()->getContent());
        $data = json_decode((string) $browser->getResponse()->getContent(), true);
        static::assertIsArray($data);

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @param list<array{type: string, options?: array<string, mixed>}> $transformations
     */
    private function map(string $target, string $type, string $sourceType, string $path, array $transformations = []): string
    {
        $id = Uuid::randomHex();
        $this->repo('activecampaign_field_mapping')->create([[
            'id' => $id,
            'connectionId' => $this->connectionId,
            'targetObject' => 'contact',
            'targetField' => $target,
            'targetFieldType' => $type,
            'sourceType' => $sourceType,
            'sourcePath' => $path,
            'transformations' => $transformations === [] ? null : $transformations,
        ]], Context::createDefaultContext());

        return $id;
    }

    private function createCustomFields(): void
    {
        $this->repo('custom_field_set')->create([[
            'name' => 'mvx_test_' . substr(Uuid::randomHex(), 0, 8),
            'config' => ['label' => ['en-GB' => 'AC test']],
            'relations' => [['entityName' => 'customer']],
            'customFields' => [
                ['name' => 'mvx_tier', 'type' => 'select', 'config' => ['componentName' => 'sw-single-select', 'options' => [
                    ['value' => 'gold', 'label' => ['en-GB' => 'Gold']], ['value' => 'silver', 'label' => ['en-GB' => 'Silver']],
                ]]],
                ['name' => 'mvx_interests', 'type' => 'select', 'config' => ['componentName' => 'sw-multi-select', 'options' => [
                    ['value' => 'books', 'label' => ['en-GB' => 'Books']], ['value' => 'music', 'label' => ['en-GB' => 'Music']],
                ]]],
                ['name' => 'mvx_anniversary', 'type' => 'datetime', 'config' => ['dateType' => 'date']],
                ['name' => 'mvx_last_call', 'type' => 'datetime', 'config' => ['dateType' => 'datetime']],
                ['name' => 'mvx_vip', 'type' => 'bool', 'config' => []],
            ],
        ]], Context::createDefaultContext());
    }

    /**
     * Field values of the last contact/sync request.
     *
     * @return list<array{field: string, value: string}>
     */
    private function syncedFieldValues(): array
    {
        $contact = self::arr($this->body($this->indexOf('contact/sync'))['contact'] ?? null);

        /** @var list<array{field: string, value: string}> $values */
        $values = $contact['fieldValues'] ?? [];

        return $values;
    }

    private function indexOf(string $path): int
    {
        $index = null;
        foreach ($this->activeCampaign->requests as $i => $request) {
            if ($request['path'] === $path) {
                $index = $i;
            }
        }
        static::assertIsInt($index, 'no request to ' . $path);

        return $index;
    }

    private function runQueue(int $limit = 200): void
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
                $message instanceof BulkSyncMessage => $this->service(BulkSyncHandler::class)($message),
                $message instanceof BulkImportStatusMessage => $this->service(BulkImportStatusHandler::class)($message),
                default => null,
            };
        }
        static::fail('The queue did not drain.');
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
     * @return list<string>
     */
    private function calls(): array
    {
        return array_map(static fn (array $request): string => $request['method'] . ' ' . $request['path'], $this->activeCampaign->requests);
    }

    private function requestCount(string $path, string $method): int
    {
        return \count(array_filter($this->activeCampaign->requests, static fn (array $request): bool => $request['path'] === $path && $request['method'] === $method));
    }

    /**
     * @return array<mixed>
     */
    private function body(int $index): array
    {
        return self::decode($this->activeCampaign->requests[$index]['body'] ?? null);
    }

    /**
     * @return array<mixed>
     */
    private static function decode(?string $body): array
    {
        $data = $body === null ? null : json_decode($body, true);

        return \is_array($data) ? $data : [];
    }

    /**
     * @return array<mixed>
     */
    private static function arr(mixed $value): array
    {
        static::assertIsArray($value);

        return $value;
    }

    private function state(string $customerId): ?string
    {
        return $this->store()->find($this->key(SyncEntity::Customer, $customerId, $this->connectionId, RemoteType::Contact))?->payloadHash;
    }

    private function changedAt(): ?string
    {
        $value = $this->connectionRow($this->connectionId)['field_mapping_changed_at'] ?? null;

        return \is_string($value) ? $value : null;
    }

    private function channelName(): string
    {
        $name = $this->db()->fetchOne(
            'SELECT `name` FROM `sales_channel_translation` WHERE `sales_channel_id` = ? AND `language_id` = ?',
            [Uuid::fromHexToBytes(TestDefaults::SALES_CHANNEL), Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)],
        );
        static::assertIsString($name);

        return $name;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function updateCustomer(string $id, array $data): void
    {
        $this->repo('customer')->update([['id' => $id] + $data], Context::createDefaultContext());
    }

    private function newRecipient(string $email): string
    {
        $id = Uuid::randomHex();
        $this->repo('newsletter_recipient')->create([[
            'id' => $id,
            'email' => $email,
            'status' => 'direct',
            'hash' => Uuid::randomHex(),
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'languageId' => Defaults::LANGUAGE_SYSTEM,
        ]], Context::createDefaultContext());

        return $id;
    }
}
