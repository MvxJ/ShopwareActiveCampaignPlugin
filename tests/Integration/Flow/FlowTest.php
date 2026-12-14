<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Flow;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Secret\ConnectionSecretStore;
use Mvx\ActiveCampaign\Connection\Secret\SecretField;
use Mvx\ActiveCampaign\Flow\Action\AbstractActiveCampaignFlowAction;
use Mvx\ActiveCampaign\Flow\Dispatch\FlowActionDispatcher;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use Mvx\ActiveCampaign\Flow\Queue\FlowActionHandler;
use Mvx\ActiveCampaign\Flow\Queue\FlowActionMessage;
use Mvx\ActiveCampaign\Flow\Trigger\Event\ContactUnsubscribedEvent;
use Mvx\ActiveCampaign\Flow\Trigger\WebhookFlowBridge;
use Mvx\ActiveCampaign\Flow\Validation\FlowSequenceConfigValidator;
use Mvx\ActiveCampaign\Lifecycle\Uninstall\FlowCleaner;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataKind;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataRefresher;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataStore;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Tests\Fixtures\Webhook\WebhookFixtures;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Connection\FakeActiveCampaign;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use Mvx\ActiveCampaign\Tracking\Event\TrackEventMessage;
use Mvx\ActiveCampaign\Webhook\Queue\ProcessWebhookEventHandler;
use Mvx\ActiveCampaign\Webhook\Queue\ProcessWebhookEventMessage;
use Mvx\ActiveCampaign\Webhook\Security\WebhookTokenStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Content\Flow\Dispatching\CachedFlowLoader;
use Shopware\Core\Content\Flow\Dispatching\StorableFlow;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Write\WriteException;
use Shopware\Core\Framework\Event\CustomerAware;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\KernelLifecycleManager;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Flow Builder actions and triggers against a fake ActiveCampaign: every action queues a
 * FlowActionMessage that the worker turns into the right call, an order flow adds the contact to an
 * automation, an API error never stops the other actions of a flow, consent defaults and the
 * override, connection-bound ids on other connections, the webhook triggers, the config validator,
 * the metadata cache and the uninstall cleanup.
 */
#[CoversClass(AbstractActiveCampaignFlowAction::class)]
#[CoversClass(FlowActionDispatcher::class)]
#[CoversClass(FlowActionHandler::class)]
#[CoversClass(WebhookFlowBridge::class)]
#[CoversClass(FlowSequenceConfigValidator::class)]
#[CoversClass(RemoteMetadataRefresher::class)]
#[CoversClass(FlowCleaner::class)]
final class FlowTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    private TestHandler $logs;

    protected function setUp(): void
    {
        $this->setUpIndexing([TestDefaults::SALES_CHANNEL], false);
        $this->config()->set(Module::FlowBuilder->configKey(), true);
        $this->config()->set(Module::Webhooks->configKey(), true);
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'flowBuilder' => true, 'webhooks' => true]);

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

    public function testActionsAndTriggersAreListedForTheFlowBuilder(): void
    {
        $browser = $this->getBrowser();
        $browser->request('GET', '/api/_info/flow-actions.json');
        $actions = self::arr(json_decode((string) $browser->getResponse()->getContent(), true));
        $ours = [];
        foreach ($actions as $action) {
            $action = self::arr($action);
            if (str_starts_with(self::text($action['name'] ?? null), 'action.mvx_active_campaign.')) {
                $ours[self::text($action['name'])] = $action['requirements'] ?? null;
            }
        }
        static::assertCount(\count(FlowActionType::cases()), $ours);
        static::assertSame(['customerAware', 'orderAware', 'activeCampaignContactAware'], $ours[FlowActionType::AddAutomation->actionName()]);

        $browser->request('GET', '/api/_info/events.json');
        $events = [];
        foreach (self::arr(json_decode((string) $browser->getResponse()->getContent(), true)) as $event) {
            $event = self::arr($event);
            $events[self::text($event['name'] ?? null)] = self::arr($event['aware'] ?? []);
        }
        foreach (['contact.unsubscribed', 'contact.subscribed', 'contact.tag_added', 'contact.tag_removed', 'deal.updated'] as $name) {
            $aware = $events['mvx_active_campaign.' . $name] ?? [];
            static::assertContains('customerAware', $aware, $name);
            static::assertContains('activeCampaignContactAware', $aware, $name);
            static::assertContains('mailAware', $aware, $name);
        }
    }

    public function testOrderPlacedFlowAddsTheContactToTheAutomation(): void
    {
        $this->createFlow('checkout.order.placed', [[FlowActionType::AddAutomation->actionName(), ['connectionId' => $this->connectionId, 'automationId' => '8', 'automationName' => 'Welcome']]]);

        $this->placeOrder($this->newOrderId());

        $envelopes = $this->flowEnvelopes();
        static::assertCount(1, $envelopes);
        static::assertSame(15000, $envelopes[0]->last(DelayStamp::class)?->getDelay(), 'delayed behind the contact sync');
        $message = $envelopes[0]->getMessage();
        static::assertInstanceOf(FlowActionMessage::class, $message);
        static::assertSame('test@example.com', $message->email);

        $this->handle($message);

        static::assertSame(['POST contact/sync', 'POST contactAutomations'], $this->calls());
        $body = self::arr(json_decode((string) $this->activeCampaign->requests[1]['body'], true));
        static::assertSame(8, self::arr($body['contactAutomation'] ?? [])['automation'] ?? null);
        static::assertIsInt(self::arr($body['contactAutomation'] ?? [])['contact'] ?? null);
    }

    public function testEveryActionQueuesAMessageAndTheWorkerMakesTheRightCall(): void
    {
        $customerId = $this->newCustomerId();
        $this->newsletterConsent($customerId);
        $connection = $this->connectionId;
        $cases = [
            [FlowActionType::AddTag, ['tags' => ['vip']], ['POST contact/sync', 'GET tags', 'GET tags', 'POST tags', 'POST contactTags']],
            [FlowActionType::RemoveTag, ['tags' => ['vip']], ['POST contact/sync', 'GET contacts/{id}/contactTags', 'DELETE contactTags/{id}']],
            [FlowActionType::SubscribeList, ['connectionId' => $connection, 'listId' => '3'], ['POST contact/sync', 'POST contactLists']],
            [FlowActionType::UnsubscribeList, ['connectionId' => $connection, 'listId' => '3'], ['POST contact/sync', 'POST contactLists']],
            [FlowActionType::AddAutomation, ['connectionId' => $connection, 'automationId' => '8'], ['POST contact/sync', 'POST contactAutomations']],
            [FlowActionType::RemoveAutomation, ['connectionId' => $connection, 'automationId' => '8'], ['POST contact/sync', 'GET contacts/{id}/contactAutomations']],
            [FlowActionType::UpdateField, ['connectionId' => $connection, 'field' => 'firstName', 'value' => 'Flow'], ['POST contact/sync']],
        ];
        // the fake has no automation runs: removing finds none (the deletes are covered by the unit test)

        foreach ($cases as [$type, $config, $calls]) {
            $before = \count($this->flowEnvelopes());
            static::assertTrue($this->dispatcher()->dispatch($type, $this->customerFlow($customerId, $config)), $type->value);
            $envelopes = $this->flowEnvelopes();
            static::assertCount($before + 1, $envelopes, $type->value);
            $message = $envelopes[$before]->getMessage();
            static::assertInstanceOf(FlowActionMessage::class, $message);
            $this->activeCampaign->requests = [];
            $this->handle($message);
            static::assertSame($calls, array_map(static fn (string $call): string => (string) preg_replace('#/\d+#', '/{id}', $call), $this->calls()), $type->value);
        }

        $body = self::arr(json_decode((string) $this->activeCampaign->requests[0]['body'], true));
        static::assertSame('Flow', self::arr($body['contact'] ?? [])['firstName'] ?? null);
    }

    public function testApiErrorsNeverStopTheOtherActionsOfTheFlow(): void
    {
        $tagId = Uuid::randomHex();
        $this->repo('tag')->create([['id' => $tagId, 'name' => 'flow-continued']], Context::createDefaultContext());
        $this->createFlow('checkout.order.placed', [
            [FlowActionType::AddAutomation->actionName(), ['connectionId' => $this->connectionId, 'automationId' => '8']],
            // an invalid config of our action is skipped with a warning, it does not throw
            [FlowActionType::AddTag->actionName(), ['tags' => ['vip']], true],
            ['action.add.order.tag', ['entity' => 'order', 'tagIds' => [$tagId => 'flow-continued']]],
        ]);
        $this->activeCampaign->override('POST', 'contactAutomations', FakeActiveCampaign::json(['message' => 'Server error'], 500));
        $orderId = $this->newOrderId();

        $this->placeOrder($orderId);

        $tags = $this->db()->fetchFirstColumn('SELECT LOWER(HEX(`tag_id`)) FROM `order_tag` WHERE `order_id` = ?', [Uuid::fromHexToBytes($orderId)]);
        static::assertContains($tagId, $tags, 'the core action after ours ran');
        $message = $this->flowEnvelopes()[0]->getMessage();
        static::assertInstanceOf(FlowActionMessage::class, $message);

        $this->handle($message);
        static::assertTrue($this->logs->hasWarningThatContains('ActiveCampaign operation failed, retry scheduled'));
        $this->handle($message->withAttempt(10));
        static::assertTrue($this->logs->hasErrorThatContains('ActiveCampaign operation gave up'));
    }

    public function testConsentIsRequiredByDefaultAndTheOverrideIsExplicit(): void
    {
        $customerId = $this->newCustomerId();
        $config = ['connectionId' => $this->connectionId, 'listId' => '3'];

        static::assertFalse($this->dispatcher()->dispatch(FlowActionType::SubscribeList, $this->customerFlow($customerId, $config)));
        static::assertTrue($this->logs->hasInfoThatContains('no newsletter consent'));
        static::assertTrue($this->dispatcher()->dispatch(FlowActionType::UnsubscribeList, $this->customerFlow($customerId, $config)), 'unsubscribing needs no consent');
        static::assertTrue($this->dispatcher()->dispatch(FlowActionType::SubscribeList, $this->customerFlow($customerId, $config + ['otherLegalBasis' => true])));

        $this->db()->executeStatement(
            'UPDATE `activecampaign_connection` SET `tracking_account_id` = ? WHERE `id` = ?',
            ['223344', Uuid::fromHexToBytes($this->connectionId)],
        );
        $this->service(ConnectionSecretStore::class)->store($this->connectionId, SecretField::EventKey, 'event-key-abcdef0123456789');
        $this->resetConnections();
        static::assertFalse($this->dispatcher()->dispatch(FlowActionType::TrackEvent, $this->customerFlow($customerId, ['eventName' => 'flow_event'])));

        $this->newsletterConsent($customerId);
        static::assertTrue($this->dispatcher()->dispatch(FlowActionType::SubscribeList, $this->customerFlow($customerId, $config)));
        static::assertTrue($this->dispatcher()->dispatch(FlowActionType::TrackEvent, $this->customerFlow($customerId, ['eventName' => 'flow_event', 'eventData' => 'x'])));
        $tracked = array_values(array_filter(
            [...$this->memoryTransport(QueueName::LIVE)->getSent()],
            static fn (Envelope $envelope): bool => $envelope->getMessage() instanceof TrackEventMessage,
        ));
        static::assertCount(1, $tracked, 'track event goes straight to the event tracking message');
        $message = $tracked[0]->getMessage();
        static::assertInstanceOf(TrackEventMessage::class, $message);
        static::assertSame(['flow_event', 'x'], [$message->event, $message->eventData]);
    }

    public function testConnectionBoundIdsAreSkippedOnOtherConnections(): void
    {
        $customerId = $this->newCustomerId();
        $host = 'other-' . substr(Uuid::randomHex(), 0, 8) . '.api-us1.com';
        $this->activeCampaign->account($host, 'other-token-000000000000000000000');
        $other = $this->saveConnection(['apiUrl' => 'https://' . $host, 'apiKey' => 'other-token-000000000000000000000']);

        static::assertFalse($this->dispatcher()->dispatch(FlowActionType::AddAutomation, $this->customerFlow($customerId, ['connectionId' => $other, 'automationId' => '8'])));
        static::assertTrue($this->logs->hasWarningThatContains('belongs to another ActiveCampaign connection'));
        static::assertTrue($this->dispatcher()->dispatch(FlowActionType::AddTag, $this->customerFlow($customerId, ['tags' => ['vip']])), 'names work on every connection');

        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'flowBuilder' => false]);
        static::assertFalse($this->dispatcher()->dispatch(FlowActionType::AddTag, $this->customerFlow($customerId, ['tags' => ['vip']])), 'module off');
    }

    public function testUnsubscribeWebhookStartsTheFlow(): void
    {
        $customerId = $this->newCustomerId();
        $email = $this->customerEmail($customerId);
        $tagId = Uuid::randomHex();
        $this->repo('tag')->create([['id' => $tagId, 'name' => 'ac-unsubscribed']], Context::createDefaultContext());
        $this->createFlow(ContactUnsubscribedEvent::EVENT_NAME, [
            ['action.add.customer.tag', ['entity' => 'customer', 'tagIds' => [$tagId => 'ac-unsubscribed']]],
            [FlowActionType::AddTag->actionName(), ['tags' => ['unsubscribed-in-ac']]],
        ]);
        $token = $this->service(WebhookTokenStore::class)->ensure($this->connectionId);

        $browser = KernelLifecycleManager::createBrowser(KernelLifecycleManager::getKernel());
        $browser->setServerParameters([]);
        $data = WebhookFixtures::data('unsubscribe', '501', $email);
        $browser->request('POST', '/api/mvx-active-campaign/webhook/' . $this->connectionId . '/' . $token, $data, [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'REMOTE_ADDR' => '203.0.113.9'], http_build_query($data));
        static::assertSame(202, $browser->getResponse()->getStatusCode());

        foreach ($this->memoryTransport(QueueName::LIVE)->getSent() as $envelope) {
            $message = $envelope->getMessage();
            if ($message instanceof ProcessWebhookEventMessage) {
                $this->service(ProcessWebhookEventHandler::class)($message);
            }
        }

        $tags = $this->db()->fetchFirstColumn('SELECT LOWER(HEX(`tag_id`)) FROM `customer_tag` WHERE `customer_id` = ?', [Uuid::fromHexToBytes($customerId)]);
        static::assertContains($tagId, $tags, 'the flow on the unsubscribe trigger ran');
        $message = $this->flowEnvelopes()[0]->getMessage() ?? null;
        static::assertInstanceOf(FlowActionMessage::class, $message);
        static::assertSame(501, $message->contactId, 'the trigger carries the ActiveCampaign contact');

        $this->activeCampaign->requests = [];
        $this->handle($message);
        static::assertNotContains('POST contact/sync', $this->calls(), 'no lookup with a known contact id');
        static::assertContains('POST contactTags', $this->calls());
    }

    public function testValidatorRejectsBadConfigs(): void
    {
        try {
            $this->createFlow('checkout.order.placed', [[FlowActionType::TrackEvent->actionName(), ['eventName' => 'Not Valid']]]);
            static::fail('invalid config was written');
        } catch (WriteException $e) {
            static::assertStringContainsString('eventName', $e->getMessage() . json_encode(iterator_to_array($e->getErrors())));
        }

        try {
            $this->createFlow('checkout.order.placed', [[FlowActionType::AddAutomation->actionName(), ['connectionId' => Uuid::randomHex(), 'automationId' => '8']]]);
            static::fail('unknown connection was written');
        } catch (WriteException $e) {
            static::assertStringContainsString('Unknown connection', json_encode(iterator_to_array($e->getErrors()), \JSON_THROW_ON_ERROR));
        }
    }

    public function testMetadataCacheAndOptionsRoute(): void
    {
        $this->activeCampaign->override('GET', 'lists', FakeActiveCampaign::json(['lists' => [['id' => '3', 'name' => 'Newsletter', 'stringid' => 'newsletter']], 'meta' => ['total' => '1']]));
        $this->activeCampaign->override('GET', 'automations', FakeActiveCampaign::json(['automations' => [['id' => '8', 'name' => 'Welcome', 'status' => '1'], ['id' => '9', 'name' => 'Old', 'status' => '2']], 'meta' => ['total' => '2']]));

        $browser = $this->getBrowser();
        $browser->request('POST', '/api/_action/mvx-active-campaign/flow/' . $this->connectionId . '/refresh');
        static::assertSame(200, $browser->getResponse()->getStatusCode(), (string) $browser->getResponse()->getContent());
        $options = self::arr(json_decode((string) $browser->getResponse()->getContent(), true));
        static::assertSame([['id' => '3', 'name' => 'Newsletter', 'status' => null, 'parentId' => null]], $options['lists'] ?? null);
        static::assertCount(2, self::arr($options['automations'] ?? []));
        static::assertSame('firstName', self::arr(self::arr($options['fields'] ?? [])[0] ?? [])['value'] ?? null);

        $store = $this->service(RemoteMetadataStore::class);
        static::assertSame('2', $store->find($this->connectionId, RemoteMetadataKind::Automation, '9')?->status);

        $browser->request('GET', '/api/_action/mvx-active-campaign/flow/connections');
        $connections = self::arr(self::arr(json_decode((string) $browser->getResponse()->getContent(), true))['connections'] ?? []);
        static::assertContains($this->connectionId, array_column($connections, 'id'));
    }

    public function testUninstallRemovesTheFlowParts(): void
    {
        $orderFlow = $this->createFlow('checkout.order.placed', [
            [FlowActionType::AddTag->actionName(), ['tags' => ['vip']]],
            ['action.add.order.tag', ['entity' => 'order', 'tagIds' => []]],
        ]);
        $triggerFlow = $this->createFlow(ContactUnsubscribedEvent::EVENT_NAME, [['action.add.customer.tag', ['entity' => 'customer', 'tagIds' => []]]]);

        (new FlowCleaner($this->db()))->clean($this->createMock(UninstallContext::class));

        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `flow` WHERE `id` = ?', [Uuid::fromHexToBytes($triggerFlow)]));
        static::assertSame(['action.add.order.tag'], $this->db()->fetchFirstColumn('SELECT `action_name` FROM `flow_sequence` WHERE `flow_id` = ?', [Uuid::fromHexToBytes($orderFlow)]));
    }

    /**
     * @param list<array{0: string, 1: array<string, mixed>, 2?: bool}> $actions action name, config, skip validation (written with SQL)
     */
    private function createFlow(string $eventName, array $actions): string
    {
        $flowId = Uuid::randomHex();
        $sequences = [];
        $raw = [];
        foreach ($actions as $position => $action) {
            $sequence = ['id' => Uuid::randomHex(), 'actionName' => $action[0], 'config' => $action[1], 'position' => $position + 1, 'displayGroup' => 1, 'trueCase' => false];
            if (($action[2] ?? false) === true) {
                $raw[] = $sequence;
            } else {
                $sequences[] = $sequence;
            }
        }
        $this->repo('flow')->create([['id' => $flowId, 'name' => 'AC flow ' . $flowId, 'eventName' => $eventName, 'priority' => 10, 'active' => true, 'sequences' => $sequences]], Context::createDefaultContext());
        foreach ($raw as $sequence) {
            $this->db()->executeStatement(
                'INSERT INTO `flow_sequence` (`id`, `flow_id`, `action_name`, `config`, `position`, `display_group`, `true_case`, `created_at`) VALUES (?, ?, ?, ?, ?, 1, 0, NOW(3))',
                [Uuid::fromHexToBytes($sequence['id']), Uuid::fromHexToBytes($flowId), $sequence['actionName'], json_encode(['tags' => ['in valid,']], \JSON_THROW_ON_ERROR), $sequence['position']],
            );
        }
        $this->registry()->index(false, [], ['flow.indexer']);
        $loader = static::getContainer()->get(CachedFlowLoader::class);
        if (method_exists($loader, 'reset')) {
            $loader->reset();
        }

        return $flowId;
    }

    private function placeOrder(string $orderId): void
    {
        $order = $this->repo('order')->search(new Criteria([$orderId]), Context::createDefaultContext())->first();
        static::assertInstanceOf(OrderEntity::class, $order);
        $factory = static::getContainer()->get(SalesChannelContextFactory::class);
        static::assertInstanceOf(AbstractSalesChannelContextFactory::class, $factory);
        $event = new CheckoutOrderPlacedEvent($factory->create(Uuid::randomHex(), TestDefaults::SALES_CHANNEL), $order);
        $dispatcher = static::getContainer()->get('event_dispatcher');
        static::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->dispatch($event, $event->getName());
    }

    /**
     * @param array<string, mixed> $config
     */
    private function customerFlow(string $customerId, array $config): StorableFlow
    {
        $flow = new StorableFlow('checkout.customer.login', Context::createDefaultContext(), [CustomerAware::CUSTOMER_ID => $customerId]);
        $flow->setConfig($config);

        return $flow;
    }

    private function newsletterConsent(string $customerId): void
    {
        $this->repo('newsletter_recipient')->create([[
            'email' => $this->customerEmail($customerId),
            'status' => 'optIn',
            'hash' => Uuid::randomHex(),
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'languageId' => Defaults::LANGUAGE_SYSTEM,
        ]], Context::createDefaultContext());
    }

    private function customerEmail(string $customerId): string
    {
        return self::text($this->db()->fetchOne('SELECT `email` FROM `customer` WHERE `id` = ?', [Uuid::fromHexToBytes($customerId)]));
    }

    /**
     * @return list<Envelope>
     */
    private function flowEnvelopes(): array
    {
        return array_values(array_filter(
            [...$this->memoryTransport(QueueName::LIVE)->getSent()],
            static fn (Envelope $envelope): bool => $envelope->getMessage() instanceof FlowActionMessage,
        ));
    }

    private function handle(FlowActionMessage $message): void
    {
        $this->service(FlowActionHandler::class)($message);
    }

    /**
     * @return list<string>
     */
    private function calls(): array
    {
        return array_map(static fn (array $request): string => $request['method'] . ' ' . $request['path'], $this->activeCampaign->requests);
    }

    private function dispatcher(): FlowActionDispatcher
    {
        return $this->service(FlowActionDispatcher::class);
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
     * @return array<mixed>
     */
    private static function arr(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
