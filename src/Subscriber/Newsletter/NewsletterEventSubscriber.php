<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Subscriber\Newsletter;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\BusinessEventPublisher;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Content\Newsletter\Event\NewsletterConfirmEvent;
use Shopware\Core\Content\Newsletter\Event\NewsletterRegisterEvent;
use Shopware\Core\Content\Newsletter\Event\NewsletterUnsubscribeEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Newsletter subscription, its double opt-in confirmation and the unsubscription.
 */
final readonly class NewsletterEventSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private BusinessEventPublisher $publisher,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            NewsletterRegisterEvent::class => 'onRegister',
            NewsletterConfirmEvent::class => 'onConfirm',
            NewsletterUnsubscribeEvent::class => 'onUnsubscribe',
        ];
    }

    public function onRegister(NewsletterRegisterEvent $event): void
    {
        $this->publish(BusinessEvent::NewsletterRegistered, $event);
    }

    public function onConfirm(NewsletterConfirmEvent $event): void
    {
        $this->publish(BusinessEvent::NewsletterConfirmed, $event);
    }

    public function onUnsubscribe(NewsletterUnsubscribeEvent $event): void
    {
        $this->publish(BusinessEvent::NewsletterUnsubscribed, $event);
    }

    private function publish(BusinessEvent $businessEvent, NewsletterRegisterEvent|NewsletterConfirmEvent|NewsletterUnsubscribeEvent $event): void
    {
        $this->publisher->publish(
            $businessEvent,
            $event->getSalesChannelId(),
            SyncEntity::NewsletterRecipient,
            $event->getNewsletterRecipientId(),
            ['status' => $event->getNewsletterRecipient()->getStatus()],
            $event->getContext(),
        );
    }
}
