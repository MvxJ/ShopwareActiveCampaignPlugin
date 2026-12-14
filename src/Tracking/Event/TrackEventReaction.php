<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Event;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\BusinessEventOccurred;
use Mvx\ActiveCampaign\Tracking\Consent\TrackingConsentInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Sends tracked business events to ActiveCampaign event tracking (queue message, no API call in
 * the request). Behavioural events passed the consent check in the gate; order_placed is not
 * behavioural (it also drives the order sync), so its consent is checked here. Events without an
 * e-mail (anonymous visitors) are not tracked: ActiveCampaign needs an existing contact.
 *
 * DeepData stays the source of orders and revenue: tracked events only add a timeline entry.
 */
final readonly class TrackEventReaction implements EventSubscriberInterface
{
    public function __construct(
        private EventTracker $tracker,
        private TrackingConsentInterface $consent,
        private TrackingEmailResolver $emails,
        private EventDataBuilder $eventData,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [BusinessEventOccurred::class => 'track'];
    }

    public function track(BusinessEventOccurred $event): void
    {
        if (!$event->event->isTracked()) {
            return;
        }
        if ($event->event === BusinessEvent::OrderPlaced && !$this->consent->isGranted()) {
            return;
        }
        if ($this->tracker->connectionFor($event->salesChannelId, $event->context)?->getId() !== $event->connectionId) {
            return;
        }

        $email = $this->emails->resolve($event);
        if ($email === null) {
            return;
        }

        $this->tracker->track($event->salesChannelId, $event->connectionId, $event->event->value, $email, $this->eventData->build($event), $event->context);
    }
}
