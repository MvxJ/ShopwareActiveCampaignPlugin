<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Subscriber;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\BusinessEventGate;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\BusinessEventOccurred;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\BusinessEventPublisher;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\RecordRefreshReaction;
use Mvx\ActiveCampaign\Subscriber\Customer\CustomerEventSubscriber;
use Mvx\ActiveCampaign\Subscriber\Newsletter\NewsletterEventSubscriber;
use Mvx\ActiveCampaign\Subscriber\Order\OrderEventSubscriber;
use Mvx\ActiveCampaign\Subscriber\Order\OrderReferenceResolver;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\Queue\SyncContactMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncEcomCustomerMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncOrderMessage;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerGroup\CustomerGroupEntity;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Checkout\Customer\Event\CustomerGroupRegistrationAccepted;
use Shopware\Core\Checkout\Customer\Event\CustomerGroupRegistrationDeclined;
use Shopware\Core\Checkout\Customer\Event\CustomerRegisterEvent;
use Shopware\Core\Checkout\Customer\Event\GuestCustomerRegisterEvent;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Content\Newsletter\Aggregate\NewsletterRecipient\NewsletterRecipientEntity;
use Shopware\Core\Content\Newsletter\Event\NewsletterConfirmEvent;
use Shopware\Core\Content\Newsletter\Event\NewsletterRegisterEvent;
use Shopware\Core\Content\Newsletter\Event\NewsletterUnsubscribeEvent;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexerRegistry;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Test\TestCaseBase\EventDispatcherBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\StateMachine\Aggregation\StateMachineState\StateMachineStateEntity;
use Shopware\Core\System\StateMachine\Event\StateMachineTransitionEvent;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * Acceptance criteria of the business events: every Shopware event leads to the expected
 * BusinessEventOccurred and record messages (and only those), toggles and the gate stop them, the
 * indexers and the subscribers never queue a change twice and ActiveCampaign is never called.
 *
 * Shopware events are dispatched directly where possible, without a DAL write, so that the
 * indexers stay silent and the messages come from the subscriber alone.
 */
#[CoversClass(BusinessEventGate::class)]
#[CoversClass(BusinessEventPublisher::class)]
#[CoversClass(RecordRefreshReaction::class)]
#[CoversClass(CustomerEventSubscriber::class)]
#[CoversClass(NewsletterEventSubscriber::class)]
#[CoversClass(OrderEventSubscriber::class)]
#[CoversClass(OrderReferenceResolver::class)]
final class BusinessEventSubscriberTest extends TestCase
{
    use ConnectionTestBehaviour;
    use EventDispatcherBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    /** @var list<BusinessEventOccurred> */
    private array $occurred = [];

    protected function setUp(): void
    {
        $this->setUpIndexing([TestDefaults::SALES_CHANNEL]);
        $this->occurred = [];
        $this->addEventListener($this->eventDispatcher(), BusinessEventOccurred::class, function (BusinessEventOccurred $event): void {
            $this->occurred[] = $event;
        });
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testCustomerRegistrationQueuesContactAndEcomCustomer(): void
    {
        $customerId = $this->freshCustomer();

        $this->eventDispatcher()->dispatch(new CustomerRegisterEvent($this->salesChannelContext(), $this->customer($customerId)));

        $this->assertOccurred(BusinessEvent::CustomerRegistered, SyncEntity::Customer, $customerId, ['guest' => false]);
        $this->assertMessages([SyncContactMessage::class => [$customerId], SyncEcomCustomerMessage::class => [$customerId]]);
    }

    public function testCustomersCreatedOutsideTheStoreApiAreNoRegistration(): void
    {
        $this->newCustomerId();

        static::assertSame([], $this->occurred, 'administration, imports: the indexer syncs them');
    }

    public function testGuestRegistrationIsDispatchedUnderItsOwnClass(): void
    {
        $customerId = $this->freshCustomer();
        $this->repo('customer')->update([['id' => $customerId, 'guest' => true]], Context::createDefaultContext());
        $this->resetSyncState();

        $this->eventDispatcher()->dispatch(new GuestCustomerRegisterEvent($this->salesChannelContext(), $this->customer($customerId)));

        $this->assertOccurred(BusinessEvent::CustomerRegistered, SyncEntity::Customer, $customerId, ['guest' => true]);
        $this->assertMessages([SyncContactMessage::class => [$customerId], SyncEcomCustomerMessage::class => [$customerId]]);
    }

    public function testCustomerGroupDecisionQueuesTheCustomer(): void
    {
        $customerId = $this->freshCustomer();
        $group = $this->customerGroup();

        $this->eventDispatcher()->dispatch(new CustomerGroupRegistrationAccepted($this->customer($customerId), $group, Context::createDefaultContext()));
        $this->assertOccurred(BusinessEvent::CustomerGroupDecided, SyncEntity::Customer, $customerId, ['customerGroupId' => $group->getId(), 'accepted' => true]);
        $this->assertMessages([SyncContactMessage::class => [$customerId], SyncEcomCustomerMessage::class => [$customerId]]);

        $this->resetSyncState();
        $this->occurred = [];
        $this->eventDispatcher()->dispatch(new CustomerGroupRegistrationDeclined($this->customer($customerId), $group, Context::createDefaultContext()));
        $this->assertOccurred(BusinessEvent::CustomerGroupDecided, SyncEntity::Customer, $customerId, ['customerGroupId' => $group->getId(), 'accepted' => false]);
    }

    public function testNewsletterEventsQueueTheRecipientContact(): void
    {
        $recipientId = $this->newNewsletterRecipientId();
        foreach ([BusinessEvent::NewsletterRegistered, BusinessEvent::NewsletterConfirmed, BusinessEvent::NewsletterUnsubscribed] as $businessEvent) {
            $this->resetSyncState();
            $recipient = $this->recipient($recipientId);
            $context = Context::createDefaultContext();
            $this->eventDispatcher()->dispatch(match ($businessEvent) {
                BusinessEvent::NewsletterRegistered => new NewsletterRegisterEvent($context, $recipient, 'https://shop.test/confirm', TestDefaults::SALES_CHANNEL),
                BusinessEvent::NewsletterConfirmed => new NewsletterConfirmEvent($context, $recipient, TestDefaults::SALES_CHANNEL),
                BusinessEvent::NewsletterUnsubscribed => new NewsletterUnsubscribeEvent($context, $recipient, TestDefaults::SALES_CHANNEL),
            });

            $this->assertOccurred($businessEvent, SyncEntity::NewsletterRecipient, $recipientId, ['status' => 'direct']);
            $this->assertMessages([SyncContactMessage::class => [$recipientId]]);
        }
    }

    public function testNewsletterRecipientOfACustomerQueuesTheCustomer(): void
    {
        $customerId = $this->freshCustomer();
        $email = $this->db()->fetchOne('SELECT `email` FROM `customer` WHERE `id` = ?', [Uuid::fromHexToBytes($customerId)]);
        $recipientId = Uuid::randomHex();
        $this->repo('newsletter_recipient')->create([[
            'id' => $recipientId, 'email' => $email, 'status' => 'optIn', 'hash' => Uuid::randomHex(),
            'salesChannelId' => TestDefaults::SALES_CHANNEL, 'languageId' => Defaults::LANGUAGE_SYSTEM,
        ]], Context::createDefaultContext());
        $this->resetSyncState();

        $this->eventDispatcher()->dispatch(new NewsletterConfirmEvent(Context::createDefaultContext(), $this->recipient($recipientId), TestDefaults::SALES_CHANNEL));

        $this->assertMessages([SyncContactMessage::class => [$customerId], SyncEcomCustomerMessage::class => [$customerId]]);
    }

    public function testOrderPlacedQueuesTheOrderAndItsCustomer(): void
    {
        $orderId = $this->newOrderId();
        $customerId = $this->db()->fetchOne('SELECT LOWER(HEX(`customer_id`)) FROM `order_customer` WHERE `order_id` = ?', [Uuid::fromHexToBytes($orderId)]);
        static::assertIsString($customerId);
        $this->resetSyncState();

        $this->eventDispatcher()->dispatch(new CheckoutOrderPlacedEvent($this->salesChannelContext(), $this->order($orderId)));

        $this->assertOccurred(BusinessEvent::OrderPlaced, SyncEntity::Order, $orderId, ['customerId' => $customerId]);
        $this->assertMessages([
            SyncOrderMessage::class => [$orderId],
            SyncContactMessage::class => [$customerId],
            SyncEcomCustomerMessage::class => [$customerId],
        ]);
    }

    public function testStateTransitionsOfOrderTransactionAndDelivery(): void
    {
        $orderId = $this->newOrderWithTransaction();
        $cases = [
            ['order', $orderId, BusinessEvent::OrderStateChanged, 'open', 'in_progress'],
            ['order_transaction', $this->childId('order_transaction', $orderId), BusinessEvent::OrderPaymentStateChanged, 'open', 'paid'],
            ['order_delivery', $this->childId('order_delivery', $orderId), BusinessEvent::OrderDeliveryStateChanged, 'open', 'shipped'],
        ];

        foreach ($cases as [$entityName, $entityId, $businessEvent, $from, $to]) {
            $this->resetSyncState();
            $this->occurred = [];
            $this->eventDispatcher()->dispatch(new StateMachineTransitionEvent($entityName, $entityId, $this->state($from), $this->state($to), Context::createDefaultContext()));

            $data = ['from' => $from, 'to' => $to];
            if ($entityName === 'order_transaction') {
                $data['transactionId'] = $entityId;
            } elseif ($entityName === 'order_delivery') {
                $data['deliveryId'] = $entityId;
            }
            $this->assertOccurred($businessEvent, SyncEntity::Order, $orderId, $data);
            $this->assertMessages([SyncOrderMessage::class => [$orderId]]);
        }

        // other state machines and draft versions are ignored
        $this->resetSyncState();
        $this->occurred = [];
        $this->eventDispatcher()->dispatch(new StateMachineTransitionEvent('product_review', $orderId, $this->state('open'), $this->state('paid'), Context::createDefaultContext()));
        $this->eventDispatcher()->dispatch(new StateMachineTransitionEvent('order', $orderId, $this->state('open'), $this->state('in_progress'), Context::createDefaultContext()->createWithVersionId(Uuid::randomHex())));
        static::assertSame([], $this->occurred);
        $this->assertMessages([]);
    }

    public function testShippedTransitionQueuesTheOrderOnceOnTheLiveLane(): void
    {
        $orderId = $this->newOrderId();
        $this->settle();

        $this->stateMachine()->transition(new Transition('order_delivery', $this->childId('order_delivery', $orderId), 'ship', 'stateId'), Context::createDefaultContext());

        $this->assertOccurred(BusinessEvent::OrderDeliveryStateChanged, SyncEntity::Order, $orderId, null);
        $envelopes = [...$this->memoryTransport(QueueName::LIVE)->getSent()];
        $orders = array_values(array_filter($envelopes, static fn ($envelope): bool => $envelope->getMessage() instanceof SyncOrderMessage));
        static::assertCount(1, $orders, 'indexer and subscriber: one message');
        $message = $orders[0]->getMessage();
        static::assertInstanceOf(SyncOrderMessage::class, $message);
        static::assertSame([$orderId], $message->entityIds);
        static::assertSame(Lane::Live, $message->lane);
        $delay = $orders[0]->last(DelayStamp::class);
        static::assertInstanceOf(DelayStamp::class, $delay);
        static::assertLessThanOrEqual(5000, $delay->getDelay(), 'sent within the debounce time');
        static::assertSame([], $this->activeCampaign->requests);
    }

    public function testQueuedIndexingAndTheSubscriberQueueAPaymentOnce(): void
    {
        $orderId = $this->newOrderWithTransaction();
        $this->settle();

        // use-queue-indexing (Sync API header, imports): the indexer runs later from the core queue
        $this->stateMachine()->transition(new Transition('order_transaction', $this->childId('order_transaction', $orderId), 'paid', 'stateId'), $this->queuedIndexingContext());
        static::assertCount(1, $this->syncMessages(QueueName::LIVE, SyncOrderMessage::class), 'subscriber: right away');

        $this->drainCoreQueue();
        static::assertCount(1, $this->syncMessages(QueueName::LIVE, SyncOrderMessage::class), 'indexer later: already queued');
    }

    public function testSwitchedOffEventSendsNothing(): void
    {
        $customerId = $this->freshCustomer();
        $this->setEventToggles(['customer_registered' => false]);

        $this->eventDispatcher()->dispatch(new CustomerRegisterEvent($this->salesChannelContext(), $this->customer($customerId)));

        static::assertSame([], $this->occurred);
        $this->assertMessages([]);

        // the other events stay on
        $this->eventDispatcher()->dispatch(new CustomerGroupRegistrationAccepted($this->customer($customerId), $this->customerGroup(), Context::createDefaultContext()));
        static::assertCount(1, $this->occurred);
    }

    public function testEverySwitchedOffEventSendsNothing(): void
    {
        $this->setEventToggles(array_fill_keys(array_map(static fn (BusinessEvent $event): string => $event->value, BusinessEvent::cases()), false));
        $customerId = $this->freshCustomer();
        $recipientId = $this->newNewsletterRecipientId();
        $orderId = $this->newOrderWithTransaction();
        $this->resetSyncState();

        $context = Context::createDefaultContext();
        foreach ([
            new CustomerRegisterEvent($this->salesChannelContext(), $this->customer($customerId)),
            new CustomerGroupRegistrationDeclined($this->customer($customerId), $this->customerGroup(), $context),
            new NewsletterRegisterEvent($context, $this->recipient($recipientId), 'https://shop.test', TestDefaults::SALES_CHANNEL),
            new NewsletterConfirmEvent($context, $this->recipient($recipientId), TestDefaults::SALES_CHANNEL),
            new NewsletterUnsubscribeEvent($context, $this->recipient($recipientId), TestDefaults::SALES_CHANNEL),
            new CheckoutOrderPlacedEvent($this->salesChannelContext(), $this->order($orderId)),
            new StateMachineTransitionEvent('order', $orderId, $this->state('open'), $this->state('completed'), $context),
            new StateMachineTransitionEvent('order_transaction', $this->childId('order_transaction', $orderId), $this->state('open'), $this->state('paid'), $context),
            new StateMachineTransitionEvent('order_delivery', $this->childId('order_delivery', $orderId), $this->state('open'), $this->state('shipped'), $context),
        ] as $event) {
            $this->eventDispatcher()->dispatch($event);
        }

        static::assertSame([], $this->occurred);
        $this->assertMessages([]);
    }

    public function testInactiveConnectionAndModuleSwitchesAreHonoured(): void
    {
        $customerId = $this->freshCustomer();

        $this->setModuleToggles($this->connectionId, ['contacts' => false, 'deepData' => true, 'productCatalog' => true]);
        $this->eventDispatcher()->dispatch(new CustomerRegisterEvent($this->salesChannelContext(), $this->customer($customerId)));
        $this->assertMessages([SyncEcomCustomerMessage::class => [$customerId]]);

        $this->resetSyncState();
        $this->occurred = [];
        $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `active` = 0 WHERE `id` = ?', [Uuid::fromHexToBytes($this->connectionId)]);
        $this->resetConnections();
        $this->eventDispatcher()->dispatch(new CustomerRegisterEvent($this->salesChannelContext(), $this->customer($customerId)));
        static::assertSame([], $this->occurred);
        $this->assertMessages([]);
    }

    public function testFailingReactionDoesNotBreakTheShop(): void
    {
        $customerId = $this->freshCustomer();
        $this->addEventListener($this->eventDispatcher(), BusinessEventOccurred::class, static function (): void {
            throw new \RuntimeException('reaction failed');
        });

        $this->eventDispatcher()->dispatch(new CustomerRegisterEvent($this->salesChannelContext(), $this->customer($customerId)));

        static::assertCount(1, $this->occurred, 'dispatched, the error was logged');
    }

    /**
     * A customer without sync state and without queued messages.
     */
    private function freshCustomer(): string
    {
        $customerId = $this->newCustomerId();
        $this->resetSyncState();

        return $customerId;
    }

    /**
     * Forgets all sync state, queued messages and business events so far (creating a customer
     * through the DAL already is a registration for Shopware).
     */
    private function resetSyncState(): void
    {
        $this->db()->executeStatement('DELETE FROM `activecampaign_sync_state`');
        $this->resetIndexing();
        $this->occurred = [];
    }

    /**
     * Every queued change counts as sent and the queues are emptied.
     */
    private function settle(): void
    {
        $this->db()->executeStatement(
            "UPDATE `activecampaign_sync_state` SET `payload_hash` = `pending_hash`, `pending_hash` = NULL, `status` = 'synced'
             WHERE `status` = 'pending' AND `pending_hash` IS NOT NULL",
        );
        $this->resetIndexing();
        $this->occurred = [];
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
     * @param array<string, scalar|null>|null $data null: not checked
     */
    private function assertOccurred(BusinessEvent $event, SyncEntity $subject, string $subjectId, ?array $data): void
    {
        static::assertCount(1, $this->occurred);
        $occurred = $this->occurred[0];
        static::assertSame($event, $occurred->event);
        static::assertSame($subject, $occurred->subject);
        static::assertSame($subjectId, $occurred->subjectId);
        static::assertSame(TestDefaults::SALES_CHANNEL, $occurred->salesChannelId);
        static::assertSame($this->connectionId, $occurred->connectionId);
        if ($data !== null) {
            static::assertSame($data, $occurred->data);
        }
    }

    /**
     * Exactly these record messages on the live lane (and none on the bulk lane), all for the test
     * connection; ActiveCampaign was not called.
     *
     * @param array<class-string<AbstractSyncRecordsMessage>, list<string>> $expected ids per message class
     */
    private function assertMessages(array $expected): void
    {
        $actual = [];
        foreach ($this->syncMessages() as $message) {
            static::assertSame($this->connectionId, $message->connectionId);
            static::assertSame(Lane::Live, $message->lane);
            $actual[$message::class] = [...($actual[$message::class] ?? []), ...$message->entityIds];
        }
        ksort($actual);
        ksort($expected);

        static::assertSame($expected, $actual);
        static::assertSame([], $this->syncMessages(QueueName::BULK));
        static::assertSame([], $this->activeCampaign->requests, 'never a synchronous ActiveCampaign call');
    }

    private function eventDispatcher(): EventDispatcherInterface
    {
        $dispatcher = static::getContainer()->get('event_dispatcher');
        static::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }

    private function stateMachine(): StateMachineRegistry
    {
        $registry = static::getContainer()->get(StateMachineRegistry::class);
        static::assertInstanceOf(StateMachineRegistry::class, $registry);

        return $registry;
    }

    private function queuedIndexingContext(): Context
    {
        $context = Context::createDefaultContext();
        $context->addState(EntityIndexerRegistry::USE_INDEXING_QUEUE);

        return $context;
    }

    private function salesChannelContext(): SalesChannelContext
    {
        $factory = static::getContainer()->get(SalesChannelContextFactory::class);
        static::assertInstanceOf(AbstractSalesChannelContextFactory::class, $factory);

        return $factory->create(Uuid::randomHex(), TestDefaults::SALES_CHANNEL);
    }

    private function customer(string $id): CustomerEntity
    {
        $customer = $this->repo('customer')->search(new Criteria([$id]), Context::createDefaultContext())->first();
        static::assertInstanceOf(CustomerEntity::class, $customer);

        return $customer;
    }

    private function customerGroup(): CustomerGroupEntity
    {
        $group = $this->repo('customer_group')->search(new Criteria([TestDefaults::FALLBACK_CUSTOMER_GROUP]), Context::createDefaultContext())->first();
        static::assertInstanceOf(CustomerGroupEntity::class, $group);

        return $group;
    }

    private function recipient(string $id): NewsletterRecipientEntity
    {
        $recipient = $this->repo('newsletter_recipient')->search(new Criteria([$id]), Context::createDefaultContext())->first();
        static::assertInstanceOf(NewsletterRecipientEntity::class, $recipient);

        return $recipient;
    }

    private function order(string $id): OrderEntity
    {
        $order = $this->repo('order')->search((new Criteria([$id]))->addAssociation('orderCustomer'), Context::createDefaultContext())->first();
        static::assertInstanceOf(OrderEntity::class, $order);

        return $order;
    }

    /**
     * An order of the fixture with a payment transaction (the fixture has none).
     */
    private function newOrderWithTransaction(): string
    {
        $orderId = $this->newOrderId();
        $openState = $this->db()->fetchOne(
            "SELECT LOWER(HEX(s.`id`)) FROM `state_machine_state` s JOIN `state_machine` m ON m.`id` = s.`state_machine_id`
             WHERE m.`technical_name` = 'order_transaction.state' AND s.`technical_name` = 'open'",
        );
        $this->repo('order_transaction')->create([[
            'orderId' => $orderId,
            'paymentMethodId' => $this->getValidPaymentMethodId(),
            'stateId' => $openState,
            'amount' => new CalculatedPrice(10.0, 10.0, new CalculatedTaxCollection(), new TaxRuleCollection()),
        ]], Context::createDefaultContext());

        return $orderId;
    }

    private function childId(string $table, string $orderId): string
    {
        $id = $this->db()->fetchOne('SELECT LOWER(HEX(`id`)) FROM `' . $table . '` WHERE `order_id` = ? LIMIT 1', [Uuid::fromHexToBytes($orderId)]);
        static::assertIsString($id);

        return $id;
    }

    private function state(string $technicalName): StateMachineStateEntity
    {
        $state = new StateMachineStateEntity();
        $state->setId(Uuid::randomHex());
        $state->setTechnicalName($technicalName);

        return $state;
    }
}
