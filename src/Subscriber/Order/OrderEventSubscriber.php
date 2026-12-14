<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Subscriber\Order;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\BusinessEventPublisher;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Defaults;
use Shopware\Core\System\StateMachine\Event\StateMachineTransitionEvent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Order placed and state changes of the order, its transactions (paid, refunded, ...) and its
 * deliveries (shipped, returned, ...). One StateMachineTransitionEvent listener covers all three
 * state machines in Shopware 6.6 and 6.7 and gives the technical names of both states.
 */
final readonly class OrderEventSubscriber implements EventSubscriberInterface
{
    private const TRANSITION_EVENTS = [
        OrderReferenceResolver::ORDER => BusinessEvent::OrderStateChanged,
        OrderReferenceResolver::TRANSACTION => BusinessEvent::OrderPaymentStateChanged,
        OrderReferenceResolver::DELIVERY => BusinessEvent::OrderDeliveryStateChanged,
    ];

    public function __construct(
        private BusinessEventPublisher $publisher,
        private OrderReferenceResolver $references,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CheckoutOrderPlacedEvent::class => 'onOrderPlaced',
            StateMachineTransitionEvent::class => 'onTransition',
        ];
    }

    public function onOrderPlaced(CheckoutOrderPlacedEvent $event): void
    {
        $this->publisher->publish(
            BusinessEvent::OrderPlaced,
            $event->getSalesChannelId(),
            SyncEntity::Order,
            $event->getOrderId(),
            ['customerId' => $event->getOrder()->getOrderCustomer()?->getCustomerId()],
            $event->getContext(),
        );
    }

    public function onTransition(StateMachineTransitionEvent $event): void
    {
        $businessEvent = self::TRANSITION_EVENTS[$event->getEntityName()] ?? null;
        if ($businessEvent === null || $event->getContext()->getVersionId() !== Defaults::LIVE_VERSION) {
            return;
        }

        try {
            $reference = $this->references->resolve($event->getEntityName(), $event->getEntityId());
        } catch (\Throwable $e) {
            $this->logger->error('Order of a state transition could not be read: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return;
        }
        if ($reference === null) {
            return;
        }

        $data = [
            'from' => $event->getFromPlace()->getTechnicalName(),
            'to' => $event->getToPlace()->getTechnicalName(),
        ];
        if ($businessEvent !== BusinessEvent::OrderStateChanged) {
            $data[$event->getEntityName() === OrderReferenceResolver::TRANSACTION ? 'transactionId' : 'deliveryId'] = strtolower($event->getEntityId());
        }

        $this->publisher->publish($businessEvent, $reference['salesChannelId'], SyncEntity::Order, $reference['orderId'], $data, $event->getContext());
    }
}
