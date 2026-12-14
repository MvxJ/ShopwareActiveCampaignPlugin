<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Contact;

use Mvx\ActiveCampaign\Admin\Controller\TagController;
use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Contact\Bulk\AbstractContactBulkWriter;
use Mvx\ActiveCampaign\Contact\Settings\ContactSettingsProvider;
use Mvx\ActiveCampaign\Contact\Tag\Change\TagRuleChangeListener;
use Mvx\ActiveCampaign\Contact\Tag\ContactTagCollector;
use Mvx\ActiveCampaign\Contact\Tag\ContactTagWriter;
use Mvx\ActiveCampaign\Contact\Tag\Event\EventTagReaction;
use Mvx\ActiveCampaign\Contact\Tag\Rule\BaseContextProvider;
use Mvx\ActiveCampaign\Contact\Tag\Rule\CustomerRuleEvaluator;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignContactIndexer;
use Mvx\ActiveCampaign\Mapping\Tag\TagRuleProvider;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\BusinessEventPublisher;
use Mvx\ActiveCampaign\Sync\Engine\BulkImportStatusHandler;
use Mvx\ActiveCampaign\Sync\Engine\BulkSyncHandler;
use Mvx\ActiveCampaign\Sync\Engine\SyncRecordsHandler;
use Mvx\ActiveCampaign\Sync\Payload\BuiltPayload;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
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
use Symfony\Component\HttpFoundation\Response;

/**
 * Tags against a fake ActiveCampaign: tags follow the rules (add and remove), tags the plugin did
 * not add are never removed, unknown rule results keep the tags, unchanged contacts cost no
 * request, event tags, the rule assignment in the Admin API, the re-check prompt, the bulk import
 * and the rule evaluation per condition (outside of a cart, on a cloned sales channel context).
 */
#[CoversClass(ContactTagCollector::class)]
#[CoversClass(ContactTagWriter::class)]
#[CoversClass(CustomerRuleEvaluator::class)]
#[CoversClass(EventTagReaction::class)]
#[CoversClass(TagRuleChangeListener::class)]
#[CoversClass(TagController::class)]
#[CoversClass(AbstractContactBulkWriter::class)]
final class TagSyncTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    /** @var array<string, int> */
    private array $handled = [];

    private string $vipGroupId;

    protected function setUp(): void
    {
        $this->setUpIndexing([TestDefaults::SALES_CHANNEL], false);
        TestPayloadBuilder::reset(false);
        $this->handled = [];
        $this->vipGroupId = Uuid::randomHex();
        $this->repo('customer_group')->create([['id' => $this->vipGroupId, 'name' => 'VIP']], Context::createDefaultContext());
        $this->resetTagServices();
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testTagFollowsTheRuleAndUnchangedContactsCostNothing(): void
    {
        $ruleId = $this->newRule('customerCustomerGroup', ['customerGroupIds' => [$this->vipGroupId], 'operator' => '=']);
        $this->addTagRule($ruleId, 'vip');

        $customerId = $this->newCustomerId();
        $this->runQueue();
        static::assertSame(['POST contact/sync', 'POST notes'], $this->calls(), 'no tag request without a tag');
        $contactId = $this->contactId($customerId);

        $this->repo('customer')->update([['id' => $customerId, 'groupId' => $this->vipGroupId]], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame(['POST contact/sync', 'GET contacts/' . $contactId . '/contactTags', 'GET tags', 'GET tags', 'POST tags', 'POST contactTags'], $this->calls());
        static::assertSame(['shopware:vip'], $this->activeCampaign->tagNamesOf($contactId));

        // unchanged: no message, no request
        $this->processor()->process(SyncEntity::Customer, [$customerId]);
        $this->runQueue();
        static::assertSame([], $this->calls());

        $contactTagId = array_key_first($this->activeCampaign->contactTags);
        $this->repo('customer')->update([['id' => $customerId, 'groupId' => TestDefaults::FALLBACK_CUSTOMER_GROUP]], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame(['POST contact/sync', 'GET contacts/' . $contactId . '/contactTags', 'DELETE contactTags/' . $contactTagId], $this->calls());
        static::assertSame([], $this->activeCampaign->tagNamesOf($contactId));
    }

    public function testManualTagsAreNeverRemoved(): void
    {
        $ruleId = $this->newRule('customerCustomerGroup', ['customerGroupIds' => [$this->vipGroupId], 'operator' => '=']);
        $tagRuleId = $this->addTagRule($ruleId, 'vip');
        $customerId = $this->newCustomerId();
        $this->runQueue();
        $contactId = $this->contactId($customerId);
        // added by hand in ActiveCampaign: with and without the prefix
        $this->activeCampaign->tagContact($contactId, $this->activeCampaign->createTag('vip'));
        $this->activeCampaign->tagContact($contactId, $this->activeCampaign->createTag('shopware:vip'));

        $this->repo('customer')->update([['id' => $customerId, 'groupId' => $this->vipGroupId]], Context::createDefaultContext());
        $this->runQueue();
        static::assertNotContains('POST contactTags', $this->calls(), 'the tag is already there');

        $this->repo('customer')->update([['id' => $customerId, 'groupId' => TestDefaults::FALLBACK_CUSTOMER_GROUP]], Context::createDefaultContext());
        $this->runQueue();
        $this->repo('customer')->update([['id' => $customerId, 'groupId' => $this->vipGroupId]], Context::createDefaultContext());
        $this->runQueue();

        // empty prefix: the rule now asks for the manual "vip"
        $this->setConnectionColumn('tag_prefix', '');
        $this->processor()->process(SyncEntity::Customer, [$customerId]);
        $this->runQueue();
        $this->repo('activecampaign_tag_rule')->delete([['id' => $tagRuleId]], Context::createDefaultContext());
        $this->resetTagServices();
        $this->processor()->process(SyncEntity::Customer, [$customerId]);
        $this->runQueue();
        $this->reindexContacts();

        static::assertSame([], $this->deletes(), 'no tag the plugin did not add is ever removed');
        static::assertSame(['shopware:vip', 'vip'], $this->activeCampaign->tagNamesOf($contactId));
    }

    public function testUnknownRuleResultKeepsTheTag(): void
    {
        $ruleId = $this->newRule('customerCustomerGroup', ['customerGroupIds' => [$this->vipGroupId], 'operator' => '=']);
        $this->addTagRule($ruleId, 'vip');
        $customerId = $this->newCustomerId();
        $this->repo('customer')->update([['id' => $customerId, 'groupId' => $this->vipGroupId]], Context::createDefaultContext());
        $this->runQueue();
        $contactId = $this->contactId($customerId);
        static::assertSame(['shopware:vip'], $this->activeCampaign->tagNamesOf($contactId));

        // an invalid rule cannot be evaluated
        $this->db()->executeStatement('UPDATE `rule` SET `invalid` = 1, `payload` = NULL WHERE `id` = ?', [Uuid::fromHexToBytes($ruleId)]);
        $this->resetTagServices();
        $this->repo('customer')->update([['id' => $customerId, 'groupId' => TestDefaults::FALLBACK_CUSTOMER_GROUP]], Context::createDefaultContext());
        $this->runQueue();

        static::assertSame([], $this->deletes());
        static::assertSame(['shopware:vip'], $this->activeCampaign->tagNamesOf($contactId));
    }

    public function testEventTagsAreAddedOnceAndStay(): void
    {
        $customerId = $this->newCustomerId();
        $this->runQueue();
        $contactId = $this->contactId($customerId);

        $this->publisher()->publish(BusinessEvent::CustomerRegistered, TestDefaults::SALES_CHANNEL, SyncEntity::Customer, $customerId, [], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame(['shopware:registered'], $this->activeCampaign->tagNamesOf($contactId));

        // switched off: no new event tags, the earned one stays
        $this->setConnectionColumn('event_tags', '{"registered": {"enabled": false}, "newsletter": {"enabled": false}}');
        $recipientId = Uuid::randomHex();
        $this->repo('newsletter_recipient')->create([[
            'id' => $recipientId,
            'email' => 'ac-' . $customerId . '@example.com',
            'status' => 'direct',
            'hash' => Uuid::randomHex(),
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'languageId' => Defaults::LANGUAGE_SYSTEM,
        ]], Context::createDefaultContext());
        $this->publisher()->publish(BusinessEvent::NewsletterRegistered, TestDefaults::SALES_CHANNEL, SyncEntity::NewsletterRecipient, $recipientId, ['status' => 'direct'], Context::createDefaultContext());
        $this->processor()->process(SyncEntity::Customer, [$customerId]);
        $this->runQueue();
        static::assertSame(['shopware:registered'], $this->activeCampaign->tagNamesOf($contactId));
        static::assertSame([], $this->deletes());

        $this->setConnectionColumn('event_tags', null);
        $this->publisher()->publish(BusinessEvent::NewsletterRegistered, TestDefaults::SALES_CHANNEL, SyncEntity::NewsletterRecipient, $recipientId, ['status' => 'direct'], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame(['shopware:newsletter', 'shopware:registered'], $this->activeCampaign->tagNamesOf($contactId), 'the recipient\'s tag belongs to the customer\'s contact');

        // first order: only when the customer has exactly one order in the connection's channels
        $this->publisher()->publish(BusinessEvent::OrderPlaced, TestDefaults::SALES_CHANNEL, SyncEntity::Order, Uuid::randomHex(), ['customerId' => $customerId], Context::createDefaultContext());
        $this->runQueue();
        static::assertNotContains('shopware:first-order', $this->activeCampaign->tagNamesOf($contactId), 'no order yet');
    }

    public function testTagRulesInTheAdminApiAndTheRecheckPrompt(): void
    {
        $ruleId = $this->newRule('customerCustomerGroup', ['customerGroupIds' => [$this->vipGroupId], 'operator' => '=']);
        $browser = $this->getBrowser();

        $browser->request('POST', '/api/activecampaign-tag-rule', [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode([
            'connectionId' => $this->connectionId,
            'ruleId' => $ruleId,
            'tagName' => 'vip',
        ]));
        static::assertSame(Response::HTTP_NO_CONTENT, $browser->getResponse()->getStatusCode(), (string) $browser->getResponse()->getContent());
        static::assertNotNull($this->connectionRow($this->connectionId)['tag_rules_changed_at'] ?? null, 'prompt to re-check');

        $browser->request('POST', '/api/activecampaign-tag-rule', [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode([
            'connectionId' => $this->connectionId,
            'ruleId' => $ruleId,
            'tagName' => 'a,b',
        ]));
        static::assertSame(Response::HTTP_BAD_REQUEST, $browser->getResponse()->getStatusCode());

        $browser->request('POST', '/api/search/rule', [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], (string) json_encode([
            'ids' => [$ruleId],
            'associations' => ['activeCampaignTagRules' => []],
        ]));
        $rule = json_decode((string) $browser->getResponse()->getContent(), true);
        static::assertIsArray($rule);
        $tagRules = self::arr(self::arr(self::arr(self::arr($rule['data'] ?? null)[0] ?? null)['extensions'] ?? null)['activeCampaignTagRules'] ?? null);
        static::assertSame('vip', self::arr($tagRules[0] ?? null)['tagName'] ?? null);

        $browser->request('POST', '/api/_action/mvx-active-campaign/tags/' . $this->connectionId . '/rule-check', [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode(['ruleIds' => [$ruleId]]));
        static::assertSame(['rules' => [$ruleId => ['incompatible' => [], 'timeBased' => false]]], json_decode((string) $browser->getResponse()->getContent(), true));

        $browser->request('POST', '/api/_action/mvx-active-campaign/tags/' . $this->connectionId . '/recheck', [], [], ['CONTENT_TYPE' => 'application/json'], '{"dismiss": true}');
        static::assertSame(Response::HTTP_OK, $browser->getResponse()->getStatusCode());
        static::assertNull($this->connectionRow($this->connectionId)['tag_rules_changed_at'] ?? null);

        $this->repo('rule')->delete([['id' => $ruleId]], Context::createDefaultContext());
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_tag_rule` WHERE `connection_id` = ?', [Uuid::fromHexToBytes($this->connectionId)]));
        static::assertNotNull($this->connectionRow($this->connectionId)['tag_rules_changed_at'] ?? null);
    }

    public function testAdminCreatesActiveCampaignTagsWithoutDuplicates(): void
    {
        $this->activeCampaign->createTag('shopware:existing');
        $browser = $this->getBrowser();
        $path = '/api/_action/mvx-active-campaign/tags/' . $this->connectionId;

        $browser->request('POST', $path, [], [], ['CONTENT_TYPE' => 'application/json'], '{"name": "shopware:new"}');
        static::assertSame(Response::HTTP_CREATED, $browser->getResponse()->getStatusCode());
        $browser->request('POST', $path, [], [], ['CONTENT_TYPE' => 'application/json'], '{"name": "Shopware:NEW"}');
        static::assertSame(Response::HTTP_OK, $browser->getResponse()->getStatusCode());
        static::assertFalse(self::arr(json_decode((string) $browser->getResponse()->getContent(), true))['created'] ?? true);

        $browser->request('GET', $path . '?search=shopware');
        $list = json_decode((string) $browser->getResponse()->getContent(), true);
        static::assertIsArray($list);
        static::assertSame([['shopware:existing', true], ['shopware:new', true]], array_map(static fn (mixed $tag): array => [self::arr($tag)['name'] ?? null, self::arr($tag)['managed'] ?? null], self::arr($list['tags'] ?? null)));
    }

    public function testRuleEvaluationPerCondition(): void
    {
        $customerId = $this->newCustomerId();
        $countryId = $this->db()->fetchOne('SELECT LOWER(HEX(`country_id`)) FROM `customer_address` WHERE `id` = ?', [Uuid::fromHexToBytes($customerId)]);
        static::assertIsString($countryId);
        $tagId = Uuid::randomHex();
        $this->repo('customer')->update([['id' => $customerId, 'tags' => [['id' => $tagId, 'name' => 'shop-tag']]]], Context::createDefaultContext());
        $this->db()->executeStatement('UPDATE `customer` SET `order_count` = 3, `last_order_date` = ? WHERE `id` = ?', [
            (new \DateTimeImmutable('-10 days'))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            Uuid::fromHexToBytes($customerId),
        ]);

        $matrix = [
            'customerCustomerGroup' => [['customerGroupIds' => [TestDefaults::FALLBACK_CUSTOMER_GROUP], 'operator' => '='], true],
            'customerBillingCountry' => [['countryIds' => [$countryId], 'operator' => '='], true],
            'customerShippingCountry' => [['countryIds' => [$countryId], 'operator' => '!='], false],
            'customerOrderCount' => [['count' => 2, 'operator' => '>='], true],
            'customerDaysSinceLastOrder' => [['daysPassed' => 30, 'operator' => '<'], true],
            'customerTag' => [['identifiers' => [$tagId], 'operator' => '='], true],
            'customerIsGuest' => [['isGuest' => false], true],
            'customerEmail' => [['email' => 'ac-' . $customerId . '@example.com', 'operator' => '='], true],
            'customerLoggedIn' => [['isLoggedIn' => true], true],
            'salesChannel' => [['salesChannelIds' => [TestDefaults::SALES_CHANNEL], 'operator' => '='], true],
            'language' => [['languageIds' => [Defaults::LANGUAGE_SYSTEM], 'operator' => '='], true],
            'dayOfWeek' => [['dayOfWeek' => (int) (new \DateTimeImmutable())->format('N'), 'operator' => '='], true],
            'cartCartAmount' => [['amount' => 0, 'operator' => '>='], false],
        ];
        $ruleIds = [];
        foreach ($matrix as $type => [$value]) {
            $ruleIds[$type] = $this->newRule($type, $value);
        }

        $results = $this->evaluator()->evaluate([$customerId], array_values($ruleIds), Context::createCLIContext())[$customerId] ?? [];
        foreach ($matrix as $type => [, $expected]) {
            static::assertSame($expected, $results[$ruleIds[$type] ?? ''] ?? 'missing', $type);
        }
    }

    public function testBulkImportAddsTagsAndContactsWithAppliedTagsAreWrittenOneByOne(): void
    {
        $ruleId = $this->newRule('alwaysValid', []);
        $tagRuleId = $this->addTagRule($ruleId, 'customer');
        $ids = $this->seedCustomers(300);
        $this->db()->executeStatement('DELETE FROM `activecampaign_sync_state`');
        $this->reindexContacts();

        $imported = 0;
        foreach ($this->activeCampaign->requests as $request) {
            if ($request['path'] === 'import/bulk_import') {
                $body = json_decode((string) $request['body'], true);
                static::assertIsArray($body);
                foreach (self::arr($body['contacts'] ?? null) as $contact) {
                    static::assertSame(['shopware:customer'], self::arr($contact)['tags'] ?? null);
                    ++$imported;
                }
            }
        }
        static::assertGreaterThanOrEqual(300, $imported);
        static::assertSame(0, $this->requestCount('contactTags'));
        $state = $this->store()->find($this->key(SyncEntity::Customer, $ids[0], $this->connectionId));
        static::assertEquals([['n' => 'shopware:customer', 'id' => null, 'ct' => null, 'own' => true]], $state?->remoteRefs['tags'] ?? null);

        // removal: bulk_import cannot remove tags, so these contacts are written one by one
        $this->repo('activecampaign_tag_rule')->delete([['id' => $tagRuleId]], Context::createDefaultContext());
        $this->resetTagServices();
        $this->reindexContacts();
        static::assertSame(0, $this->requestCount('import/bulk_import'));
        static::assertGreaterThanOrEqual(300, \count($this->deletes()));
        static::assertSame([], $this->activeCampaign->contactTags);
    }

    public function testRuleEvaluationOfThreeThousandCustomersStaysCheap(): void
    {
        foreach (['customerCustomerGroup' => ['customerGroupIds' => [$this->vipGroupId], 'operator' => '='], 'customerOrderCount' => ['count' => 1, 'operator' => '>='], 'alwaysValid' => []] as $type => $value) {
            $this->addTagRule($this->newRule($type, $value), $type);
        }
        $ids = $this->seedCustomers(3000);
        $factory = static::getContainer()->get(PayloadFactory::class);
        static::assertInstanceOf(PayloadFactory::class, $factory);
        $connection = $this->connectionEntity();

        $started = hrtime(true);
        $queries = $this->queryCount();
        $tagged = 0;
        foreach (array_chunk($ids, 200) as $chunk) {
            foreach ($factory->build(SyncEntity::Customer, RemoteType::Contact, $chunk, $connection, Context::createCLIContext()) as $draft) {
                if ($draft instanceof BuiltPayload && isset($draft->payload['tags'])) {
                    ++$tagged;
                }
            }
        }
        $perCustomerMs = (hrtime(true) - $started) / 1_000_000 / \count($ids);
        $queriesPerChunk = ($this->queryCount() - $queries) / 15;

        static::assertSame(3000, $tagged);
        static::assertLessThan(5.0, $perCustomerMs, 'build time per customer including rules');
        static::assertLessThan(60, $queriesPerChunk, 'queries per 200 customers');
        fwrite(\STDERR, \sprintf("\nTag rules: %.2f ms per customer, %.1f queries per 200 customers\n", $perCustomerMs, $queriesPerChunk));
    }

    /**
     * @param array<string, mixed> $value
     */
    private function newRule(string $type, array $value): string
    {
        $id = Uuid::randomHex();
        $this->repo('rule')->create([[
            'id' => $id,
            'name' => 'Tag rule ' . $type,
            'priority' => 1,
            'conditions' => [['type' => $type, 'value' => $value === [] ? null : $value]],
        ]], Context::createDefaultContext());

        return $id;
    }

    private function addTagRule(string $ruleId, string $tagName): string
    {
        $id = Uuid::randomHex();
        $this->repo('activecampaign_tag_rule')->create([[
            'id' => $id,
            'connectionId' => $this->connectionId,
            'ruleId' => $ruleId,
            'tagName' => $tagName,
        ]], Context::createDefaultContext());
        $this->resetTagServices();

        return $id;
    }

    private function resetTagServices(): void
    {
        foreach ([TagRuleProvider::class, CustomerRuleEvaluator::class, BaseContextProvider::class, ContactSettingsProvider::class] as $class) {
            $service = static::getContainer()->get($class);
            static::assertTrue(method_exists($service, 'reset'));
            $service->reset();
        }
    }

    private function setConnectionColumn(string $column, ?string $value): void
    {
        $this->db()->executeStatement(
            'UPDATE `activecampaign_connection` SET `' . $column . '` = ? WHERE `id` = ?',
            [$value, Uuid::fromHexToBytes($this->connectionId)],
        );
        $this->resetTagServices();
        $this->resetConnections();
    }

    private function contactId(string $customerId): int
    {
        $id = $this->store()->find($this->key(SyncEntity::Customer, $customerId, $this->connectionId))?->remoteId;
        static::assertIsNumeric($id);

        return (int) $id;
    }

    private function reindexContacts(): void
    {
        $this->resetIndexing();
        $this->handled = [];
        $this->activeCampaign->requests = [];
        $this->registry()->index(false, [ActiveCampaignContactIndexer::OPTION_ECOM_CUSTOMER], [ActiveCampaignContactIndexer::NAME]);
        $this->runQueue(3000, false);
    }

    /**
     * Handles the plugin's queued messages (live and bulk, delays ignored) until both are empty.
     */
    private function runQueue(int $limit = 200, bool $resetRequests = true): void
    {
        $this->drainCoreQueue();
        if ($resetRequests) {
            $this->activeCampaign->requests = [];
        }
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

    private function publisher(): BusinessEventPublisher
    {
        return $this->service(BusinessEventPublisher::class);
    }

    private function evaluator(): CustomerRuleEvaluator
    {
        return $this->service(CustomerRuleEvaluator::class);
    }

    private function connectionEntity(): \Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity
    {
        $connection = $this->service(\Mvx\ActiveCampaign\Connection\ConnectionResolver::class)->get($this->connectionId, Context::createCLIContext());
        static::assertNotNull($connection);

        return $connection;
    }

    /**
     * @return list<string>
     */
    private function calls(): array
    {
        return array_map(static fn (array $request): string => $request['method'] . ' ' . $request['path'], $this->activeCampaign->requests);
    }

    /**
     * @return list<string> DELETE requests of contact tags since the last reset
     */
    private function deletes(): array
    {
        return array_values(array_filter($this->calls(), static fn (string $call): bool => str_starts_with($call, 'DELETE contactTags')));
    }

    /**
     * @return array<mixed>
     */
    private static function arr(mixed $value): array
    {
        static::assertIsArray($value);

        return $value;
    }

    private function requestCount(string $path): int
    {
        return \count(array_filter($this->activeCampaign->requests, static fn (array $request): bool => $request['path'] === $path));
    }

    /**
     * Copies of one customer, inserted with plain SQL (no indexing).
     *
     * @return list<string>
     */
    private function seedCustomers(int $count): array
    {
        $templateId = $this->newCustomerId();
        $columns = array_values(array_filter(
            $this->db()->fetchFirstColumn('SELECT `COLUMN_NAME` FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = \'customer\' AND `EXTRA` NOT LIKE \'%GENERATED%\''),
            static fn (mixed $column): bool => \is_string($column) && !\in_array($column, ['id', 'email', 'customer_number', 'auto_increment'], true),
        ));
        $list = implode(', ', array_map(static fn (string $column): string => '`' . $column . '`', $columns));

        $ids = [];
        foreach (array_chunk(range(1, $count), 500) as $chunk) {
            $values = [];
            $parameters = [];
            foreach ($chunk as $ignored) {
                $id = Uuid::randomHex();
                $ids[] = $id;
                $values[] = 'SELECT UNHEX(?), ?, ?, ' . $list . ' FROM `customer` WHERE `id` = UNHEX(?)';
                array_push($parameters, $id, 'seed-' . $id . '@example.com', 'S-' . $id, $templateId);
            }
            $this->db()->executeStatement('INSERT INTO `customer` (`id`, `email`, `customer_number`, ' . $list . ') ' . implode(' UNION ALL ', $values), $parameters);
        }

        return $ids;
    }
}
