<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Preference;

use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentStore;
use Shopware\Core\Checkout\Customer\CustomerEvents;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * A customer's list preferences and SMS/WhatsApp consents follow a changed e-mail address.
 */
final readonly class CustomerEmailListener implements EventSubscriberInterface
{
    public function __construct(
        private ListPreferenceStore $store,
        private ?ChannelConsentStore $channelConsents = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [CustomerEvents::CUSTOMER_WRITTEN_EVENT => 'onWritten'];
    }

    public function onWritten(EntityWrittenEvent $event): void
    {
        foreach ($event->getWriteResults() as $result) {
            $email = $result->getPayload()['email'] ?? null;
            $id = $result->getPrimaryKey();
            if (\is_string($email) && $email !== '' && \is_string($id)) {
                $this->store->moveCustomer($id, $email);
                $this->channelConsents?->moveCustomer($id, $email);
            }
        }
    }
}
