<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Subscriber\Customer;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\BusinessEventPublisher;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Checkout\Customer\CustomerEvents;
use Shopware\Core\Checkout\Customer\Event\CustomerGroupRegistrationAccepted;
use Shopware\Core\Checkout\Customer\Event\CustomerGroupRegistrationDeclined;
use Shopware\Core\Checkout\Customer\Event\CustomerRegisterEvent;
use Shopware\Core\Checkout\Customer\Event\GuestCustomerRegisterEvent;
use Shopware\Core\Framework\Api\Context\SalesChannelApiSource;
use Shopware\Core\Framework\DataAbstractionLayer\EntityWriteResult;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Storefront registration (also of guests and after the double opt-in confirmation) and the decision on a
 * requested customer group. Customer deletes are captured by Subscriber\Delete before the delete.
 */
final class CustomerEventSubscriber implements EventSubscriberInterface, ResetInterface
{
    /** @var array<string, true> customers created through the DAL outside the Store API */
    private array $createdOutsideStoreApi = [];

    public function __construct(
        private readonly BusinessEventPublisher $publisher,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // GuestCustomerRegisterEvent extends CustomerRegisterEvent but is dispatched under its own name
        return [
            // before Shopware's CustomerFlowEventsSubscriber, which turns these writes into registrations
            CustomerEvents::CUSTOMER_WRITTEN_EVENT => ['onCustomerWritten', 100],
            CustomerRegisterEvent::class => 'onRegister',
            GuestCustomerRegisterEvent::class => 'onRegister',
            CustomerGroupRegistrationAccepted::class => 'onGroupDecided',
            CustomerGroupRegistrationDeclined::class => 'onGroupDecided',
        ];
    }

    /**
     * Shopware also dispatches the registration event (with a sales channel context) for every
     * customer created through the DAL outside the Store API: administration, imports, Sync API.
     * Those are no sign-ups and the indexer syncs them (imports in batches on the bulk lane).
     */
    public function onCustomerWritten(EntityWrittenEvent $event): void
    {
        if ($event->getContext()->getSource() instanceof SalesChannelApiSource) {
            return;
        }

        foreach ($event->getWriteResults() as $result) {
            $id = $result->getPrimaryKey();
            if ($result->getOperation() === EntityWriteResult::OPERATION_INSERT && \is_string($id)) {
                $this->createdOutsideStoreApi[strtolower($id)] = true;
            }
        }
    }

    public function onRegister(CustomerRegisterEvent $event): void
    {
        $customerId = strtolower($event->getCustomerId());
        if (isset($this->createdOutsideStoreApi[$customerId])) {
            unset($this->createdOutsideStoreApi[$customerId]);

            return;
        }

        $this->publisher->publish(
            BusinessEvent::CustomerRegistered,
            $event->getSalesChannelId(),
            SyncEntity::Customer,
            $event->getCustomerId(),
            ['guest' => $event->getCustomer()->getGuest()],
            $event->getContext(),
        );
    }

    public function reset(): void
    {
        $this->createdOutsideStoreApi = [];
    }

    public function onGroupDecided(CustomerGroupRegistrationAccepted|CustomerGroupRegistrationDeclined $event): void
    {
        $this->publisher->publish(
            BusinessEvent::CustomerGroupDecided,
            $event->getSalesChannelId(),
            SyncEntity::Customer,
            $event->getCustomerId(),
            ['customerGroupId' => $event->getCustomerGroupId(), 'accepted' => $event instanceof CustomerGroupRegistrationAccepted],
            $event->getContext(),
        );
    }
}
