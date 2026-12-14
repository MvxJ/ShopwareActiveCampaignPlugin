<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Crm;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Crm\Account\AccountPayloadBuilder;
use Mvx\ActiveCampaign\Crm\Account\AccountResolver;
use Mvx\ActiveCampaign\Crm\Account\AccountWriter;
use Mvx\ActiveCampaign\Crm\Deal\DealPayloadBuilder;
use Mvx\ActiveCampaign\Crm\Deal\DealWriter;
use Mvx\ActiveCampaign\Crm\Event\ActiveCampaignDealUpdatedEvent;
use Mvx\ActiveCampaign\Crm\Event\DealWebhookSubscriber;
use Mvx\ActiveCampaign\Crm\Settings\CrmSettingsProvider;
use Mvx\ActiveCampaign\Crm\Setup\DefaultPipelineCreator;
use Mvx\ActiveCampaign\Flow\Execution\CrmActionExecutor;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use Mvx\ActiveCampaign\Flow\Queue\FlowActionHandler;
use Mvx\ActiveCampaign\Flow\Queue\FlowActionMessage;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Ecom\EcomTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use Mvx\ActiveCampaign\Webhook\Event\ActiveCampaignWebhookReceivedEvent;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookEventStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Acceptance criteria of the CRM module against a fake ActiveCampaign: a B2B order creates the
 * company's account (once, shared by its customers, contacts linked) and a deal in the mapped
 * stage; state changes move the deal only when the mapped stage changes (won on completion); the
 * comment becomes one note; an order above the threshold creates one task for the configured user;
 * field mappings reach accounts and deals; the flow actions; the deal_update event; the module gate.
 */
#[CoversClass(AccountPayloadBuilder::class)]
#[CoversClass(AccountWriter::class)]
#[CoversClass(AccountResolver::class)]
#[CoversClass(DealPayloadBuilder::class)]
#[CoversClass(DealWriter::class)]
#[CoversClass(CrmActionExecutor::class)]
#[CoversClass(DealWebhookSubscriber::class)]
#[CoversClass(DefaultPipelineCreator::class)]
final class CrmSyncTest extends TestCase
{
    use ConnectionTestBehaviour;
    use EcomTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    private const RULES = [
        ['machine' => 'order', 'state' => 'completed', 'stageId' => '13', 'status' => 'won'],
        ['machine' => 'order', 'state' => 'cancelled', 'stageId' => null, 'status' => 'lost'],
        ['machine' => 'delivery', 'state' => 'shipped', 'stageId' => '12', 'status' => null],
        ['machine' => 'payment', 'state' => 'paid', 'stageId' => '11', 'status' => null],
        ['machine' => 'order', 'state' => 'open', 'stageId' => '10', 'status' => null],
    ];

    protected function setUp(): void
    {
        $this->setUpEcom();
        $config = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $config);
        $config->set(Module::Crm->configKey(), true);
        $config->set(Module::DeepData->configKey(), false);
        $config->set(Module::AbandonedCart->configKey(), false);
        $this->setModuleToggles($this->connectionId, ['contacts' => false, 'crm' => true]);
        $this->crmSettings([]);
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testB2bOrderCreatesTheAccountOnceAndADealInTheMappedStage(): void
    {
        $first = $this->newB2bCustomer('Acme GmbH', 'DE 123 456 789');
        $second = $this->newB2bCustomer('ACME GmbH ', 'DE123456789');
        $order = $this->placeOrder([$this->product()], ['customerComment' => 'Please call before delivery'], $first);
        $this->runQueue();

        static::assertCount(1, $this->activeCampaign->crm['accounts'] ?? [], 'one account per company (VAT id), created under the lock');
        $accountId = (string) array_key_first($this->activeCampaign->crm['accounts']);
        static::assertSame(['name' => 'Acme GmbH'], $this->activeCampaign->crm['accounts'][(int) $accountId]);
        static::assertSame(1, $this->callCount('GET accounts'), 'searched by name once');
        $links = array_values($this->activeCampaign->crm['accountContacts'] ?? []);
        static::assertCount(2, $links, 'both customers are linked to the account');
        static::assertSame([$accountId, $accountId], array_map(static fn (array $link): string => \is_scalar($link['account'] ?? null) ? (string) $link['account'] : '', $links));
        static::assertSame($accountId, $this->state(SyncEntity::Customer, $second, RemoteType::Account)?->remoteId);

        $deal = $this->bodyOf('POST deals');
        static::assertSame(['Order #AC-' . substr($order['orderId'], 0, 10), 9499, 'eur', '3', '10', '2', $accountId, 0], [$deal['title'], $deal['value'], $deal['currency'], $deal['group'], $deal['stage'], $deal['owner'], $deal['account'], $deal['status']]);
        static::assertIsNumeric($deal['contact'] ?? null);
        $dealId = $this->state(SyncEntity::Order, $order['orderId'], RemoteType::Deal)?->remoteId;
        static::assertNotNull($dealId);
        static::assertSame(['note' => 'Please call before delivery', 'relid' => (int) $dealId, 'reltype' => 'Deal'], $this->bodyOf('POST notes'));
        static::assertSame(1, $this->callCount('POST notes'));

        // a re-sync of the unchanged order and customers sends nothing
        $this->processor()->process(SyncEntity::Order, [$order['orderId']]);
        $this->processor()->process(SyncEntity::Customer, [$first, $second]);
        $this->runQueue();
        static::assertSame([], $this->calls());
    }

    public function testStatusChangesMoveTheDealOnlyWhenTheMappedStageChanges(): void
    {
        $order = $this->placeOrder([$this->product()], ['customerComment' => 'Deliver to gate 2'], $this->newB2bCustomer('Stage AG', null));
        $this->runQueue();
        $dealId = $this->state(SyncEntity::Order, $order['orderId'], RemoteType::Deal)?->remoteId;
        static::assertNotNull($dealId);

        $this->transition('order_transaction', $this->childId('order_transaction', $order['orderId']), 'paid');
        static::assertSame(['PUT deals/' . $dealId], $this->calls());
        static::assertSame(['stage' => '11'], $this->bodyOf('PUT deals/' . $dealId));

        $this->transition('order_delivery', $this->childId('order_delivery', $order['orderId']), 'ship');
        static::assertSame(['stage' => '12'], $this->bodyOf('PUT deals/' . $dealId));

        // a sales rep moves the deal by hand; an unrelated order edit does not move it back
        $this->activeCampaign->crm['deals'][(int) $dealId]['stage'] = '99';
        $this->repo('order')->update([['id' => $order['orderId'], 'customerComment' => 'ring twice']], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame([], $this->calls(), 'same mapped stage: no PUT, the comment note exists already');
        static::assertSame('99', $this->activeCampaign->crm['deals'][(int) $dealId]['stage']);

        $this->transition('order', $order['orderId'], 'process');
        static::assertSame([], $this->calls(), 'in progress: still shipped');
        $this->transition('order', $order['orderId'], 'complete');
        static::assertSame(['stage' => '13', 'status' => 1], $this->bodyOf('PUT deals/' . $dealId));
    }

    public function testOrderAboveTheThresholdCreatesOneTaskForTheConfiguredUser(): void
    {
        // net amounts: one product 79.82, two products 163.86
        $this->crmSettings(['taskThreshold' => 100, 'taskAssigneeId' => '7', 'taskDueDays' => 3]);
        $small = $this->placeOrder([$this->product()], [], $this->newB2bCustomer('Small GmbH', null));
        $big = $this->placeOrder([$this->product(), $this->product()], [], $this->newB2bCustomer('Big GmbH', null));
        $this->runQueue();

        static::assertSame(1, $this->callCount('POST dealTasks'), 'only the order at or above 100 (net, default currency)');
        $task = $this->bodyOf('POST dealTasks');
        $dealId = (int) $this->state(SyncEntity::Order, $big['orderId'], RemoteType::Deal)?->remoteId;
        static::assertSame(['deal', $dealId, '7', '1', 0], [$task['ownerType'], $task['relid'], $task['assignee'], $task['dealTasktype'], $task['status']]);
        static::assertIsString($task['title']);
        static::assertStringStartsWith('Follow up order #', $task['title']);
        static::assertNotNull($this->state(SyncEntity::Order, $small['orderId'], RemoteType::Deal)?->remoteId);

        $this->transition('order_transaction', $this->childId('order_transaction', $big['orderId']), 'paid');
        static::assertSame(0, $this->callCount('POST dealTasks'), 'the task is created once');
    }

    public function testFieldMappingsReachTheAccountAndTheDeal(): void
    {
        $this->mapping('account', 'field:5', 'customer.customerNumber');
        $this->mapping('deal', 'field:6', 'order.orderNumber');
        $customer = $this->newB2bCustomer('Fields KG', null);
        $order = $this->placeOrder([$this->product()], [], $customer);
        $this->runQueue();

        $accountId = $this->state(SyncEntity::Customer, $customer, RemoteType::Account)?->remoteId;
        static::assertSame(['fields' => [['customFieldId' => 5, 'fieldValue' => 'AC-' . substr($customer, 0, 8)]]], $this->bodyOf('PUT accounts/' . $accountId));
        static::assertSame([['customFieldId' => 6, 'fieldValue' => 'AC-' . substr($order['orderId'], 0, 10)]], $this->bodyOf('POST deals')['fields']);
    }

    public function testB2cOrdersOnlyWithScopeAllAndNothingWithoutTheCrmModule(): void
    {
        $guest = $this->placeOrder([$this->product()]);
        $this->runQueue();
        static::assertSame(0, $this->callCount('POST deals'), 'B2B scope: no company, no deal');
        static::assertSame(DealPayloadBuilder::SKIP_OUT_OF_SCOPE, $this->buildSkip($guest['orderId']));

        $this->crmSettings(['dealScope' => 'all']);
        $this->processor()->process(SyncEntity::Order, [$guest['orderId']]);
        $this->runQueue();
        static::assertSame(1, $this->callCount('POST deals'));
        static::assertArrayNotHasKey('account', $this->bodyOf('POST deals'));

        // the plan has no CRM: the module gate stops everything
        $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `features` = ? WHERE `id` = ?', ['{"crm":"unavailable"}', Uuid::fromHexToBytes($this->connectionId)]);
        $this->resetConnections();
        $this->placeOrder([$this->product()], [], $this->newB2bCustomer('Gate GmbH', null));
        $this->runQueue();
        static::assertSame([], $this->calls());
    }

    public function testFlowActionsCreateTheDealANoteAndATask(): void
    {
        $guest = $this->placeOrder([$this->product()]);
        $this->runQueue();
        static::assertSame(0, $this->callCount('POST deals'));

        // create_task before the deal exists: retried with backoff
        $this->flowAction(FlowActionType::CreateTask, $guest, ['connectionId' => $this->connectionId, 'title' => 'Call the buyer', 'dueDays' => 1, 'assigneeId' => '8']);
        static::assertSame(0, $this->callCount('POST dealTasks'));
        $retries = array_filter([...$this->memoryTransport(QueueName::LIVE)->getSent()], static fn ($envelope): bool => $envelope->getMessage() instanceof FlowActionMessage);
        static::assertCount(1, $retries);

        // create_deal forces the deal outside the deal scope (with its stage)
        $this->flowAction(FlowActionType::CreateDeal, $guest, ['connectionId' => $this->connectionId, 'stageId' => '12']);
        $this->runQueue();
        static::assertSame('12', $this->bodyOf('POST deals')['stage']);
        $dealId = (int) $this->state(SyncEntity::Order, $guest['orderId'], RemoteType::Deal)?->remoteId;

        $this->flowAction(FlowActionType::AddNote, $guest, ['text' => 'VIP customer']);
        static::assertSame(['note' => 'VIP customer', 'relid' => $dealId, 'reltype' => 'Deal'], $this->bodyOf('POST notes'));
        $this->flowAction(FlowActionType::CreateTask, $guest, ['connectionId' => $this->connectionId, 'title' => 'Call the buyer', 'dueDays' => 1, 'assigneeId' => '8']);
        $task = $this->bodyOf('POST dealTasks');
        static::assertSame(['Call the buyer', $dealId, '8'], [$task['title'], $task['relid'], $task['assignee']]);

        // later state changes keep the forced deal in sync
        $this->transition('order', $guest['orderId'], 'cancel');
        static::assertSame(['status' => 2], $this->bodyOf('PUT deals/' . $dealId));
    }

    public function testDealUpdateWebhookDispatchesTheEventWithTheOrder(): void
    {
        $order = $this->placeOrder([$this->product()], [], $this->newB2bCustomer('Hook GmbH', null));
        $this->runQueue();
        $dealId = (string) $this->state(SyncEntity::Order, $order['orderId'], RemoteType::Deal)?->remoteId;

        $events = [];
        $dispatcher = static::getContainer()->get('event_dispatcher');
        static::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $listener = static function (ActiveCampaignDealUpdatedEvent $event) use (&$events): void {
            $events[] = $event;
        };
        $dispatcher->addListener(ActiveCampaignDealUpdatedEvent::class, $listener);
        try {
            $dispatcher->dispatch(new ActiveCampaignWebhookReceivedEvent($this->connectionId, 'deal_update', ['deal' => ['id' => $dealId, 'stageid' => '12', 'pipelineid' => '3', 'status' => '0']], WebhookEventStatus::Processed, Context::createDefaultContext()));
            $dispatcher->dispatch(new ActiveCampaignWebhookReceivedEvent($this->connectionId, 'deal_update', ['deal' => ['id' => '987654']], WebhookEventStatus::Processed, Context::createDefaultContext()));
        } finally {
            $dispatcher->removeListener(ActiveCampaignDealUpdatedEvent::class, $listener);
        }

        static::assertCount(2, $events);
        static::assertSame([$dealId, $order['orderId'], '12', '3', '0'], [$events[0]->dealId, $events[0]->orderId, $events[0]->stageId, $events[0]->pipelineId, $events[0]->status]);
        static::assertNull($events[1]->orderId, 'a deal the plugin did not create');
    }

    public function testDefaultPipelineIsCreatedOnceWithItsRules(): void
    {
        $creator = $this->service(DefaultPipelineCreator::class);
        $client = $this->service(ConnectionClientProvider::class)->forConnection($this->connectionId);
        $first = $creator->create($client, $this->connectionId, 'EUR');
        $second = $creator->create($client, $this->connectionId, 'EUR');

        static::assertSame($first, $second, 'reused by title');
        static::assertCount(1, $this->activeCampaign->crm['dealGroups'] ?? []);
        static::assertCount(4, $this->activeCampaign->crm['dealStages'] ?? []);
        $settings = $this->service(CrmSettingsProvider::class)->forConnection($this->connectionId);
        static::assertSame([$first['pipelineId'], $first['stages']['new']], [$settings->pipelineId, $settings->defaultStageId]);
        static::assertSame($first['stages']['completed'], $settings->stageRules[0]->stageId);
    }

    /**
     * @param array<string, mixed> $override
     */
    private function crmSettings(array $override): void
    {
        $settings = $override + ['pipelineId' => '3', 'defaultStageId' => '10', 'stageRules' => self::RULES, 'dealOwnerId' => '2'];
        $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `crm_settings` = ? WHERE `id` = ?', [json_encode($settings, \JSON_THROW_ON_ERROR), Uuid::fromHexToBytes($this->connectionId)]);
        $this->service(CrmSettingsProvider::class)->reset();
    }

    private function product(): string
    {
        return $this->newCatalogProduct('crm-' . substr(Uuid::randomHex(), -8));
    }

    private function newB2bCustomer(string $company, ?string $vatId): string
    {
        $id = $this->newCustomerId();
        $this->repo('customer')->update([['id' => $id, 'company' => $company, 'vatIds' => $vatId === null ? null : [$vatId]]], Context::createDefaultContext());

        return $id;
    }

    private function mapping(string $target, string $field, string $path): void
    {
        $this->repo('activecampaign_field_mapping')->create([[
            'connectionId' => $this->connectionId,
            'targetObject' => $target,
            'targetField' => $field,
            'targetFieldType' => 'text',
            'sourceType' => 'field',
            'sourcePath' => $path,
            'direction' => 'out',
        ]], Context::createDefaultContext());
    }

    private function transition(string $entity, string $id, string $action): void
    {
        $registry = static::getContainer()->get(StateMachineRegistry::class);
        static::assertInstanceOf(StateMachineRegistry::class, $registry);
        $registry->transition(new Transition($entity, $id, $action, 'stateId'), Context::createDefaultContext());
        $this->runQueue();
    }

    /**
     * @param array{orderId: string, customerId: string, email: string} $order
     * @param array<string, mixed>                                      $config
     */
    private function flowAction(FlowActionType $type, array $order, array $config): void
    {
        $this->activeCampaign->requests = [];
        $this->service(FlowActionHandler::class)(new FlowActionMessage($this->connectionId, $type->value, $order['email'], null, $config + ['orderId' => $order['orderId']], time()));
    }

    private function buildSkip(string $orderId): ?string
    {
        $connection = $this->service(\Mvx\ActiveCampaign\Connection\ConnectionResolver::class)->get($this->connectionId, Context::createCLIContext());
        static::assertNotNull($connection);
        $result = $this->service(DealPayloadBuilder::class)->build([$orderId], $connection, Context::createCLIContext())[$orderId] ?? null;

        return $result instanceof \Mvx\ActiveCampaign\Sync\Payload\SkipReason ? $result->code : null;
    }

    private function callCount(string $call): int
    {
        return \count(array_filter($this->calls(), static fn (string $made): bool => $made === $call));
    }
}
