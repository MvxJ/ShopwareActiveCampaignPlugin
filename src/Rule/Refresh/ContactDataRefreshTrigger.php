<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Refresh;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Rule\Data\RuleUsageFlag;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Shopware\Core\Checkout\Customer\Event\CustomerLoginEvent;
use Shopware\Core\Checkout\Customer\Event\CustomerRegisterEvent;
use Shopware\Core\Checkout\Customer\Event\GuestCustomerRegisterEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Queues the login refresh of the customer's ActiveCampaign data (bulk lane, delayed so that a new
 * contact is synced first) when some rule uses an ActiveCampaign condition. Login and checkout never
 * wait for ActiveCampaign; the data is there a few seconds later.
 */
final readonly class ContactDataRefreshTrigger implements EventSubscriberInterface
{
    public const DELAY_MS = 20000;

    public function __construct(
        private RuleUsageFlag $usage,
        private ConnectionModuleGate $gate,
        private SyncDispatcher $dispatcher,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CustomerLoginEvent::class => 'onCustomer',
            CustomerRegisterEvent::class => 'onCustomer',
            GuestCustomerRegisterEvent::class => 'onCustomer',
        ];
    }

    public function onCustomer(CustomerLoginEvent|CustomerRegisterEvent $event): void
    {
        if (!$this->usage->anyRuleUsesAcConditions()) {
            return;
        }
        $context = $event->getSalesChannelContext();
        $connection = $this->gate->connectionFor(Module::RuleBuilder, $context->getSalesChannelId(), $context->getContext());
        if ($connection !== null) {
            $this->dispatcher->dispatch(new RefreshContactDataMessage($connection->getId(), $event->getCustomer()->getId()), self::DELAY_MS);
        }
    }
}
