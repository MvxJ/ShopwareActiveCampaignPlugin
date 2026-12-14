<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Tag\Event;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Config\EventTag;
use Mvx\ActiveCampaign\Contact\Settings\ContactSettingsProvider;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\BusinessEventOccurred;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Records event tags (registered, first order, newsletter subscription) of the event's record.
 * Runs before RecordRefreshReaction, which then re-syncs the contact: its payload contains the tag.
 * No call to ActiveCampaign (contract of business event reactions). A switched off event tag is not
 * recorded; tags recorded before stay.
 */
final readonly class EventTagReaction implements EventSubscriberInterface
{
    public function __construct(
        private EventTagStore $store,
        private ContactSettingsProvider $settings,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [BusinessEventOccurred::class => ['record', 10]];
    }

    public function record(BusinessEventOccurred $event): void
    {
        $target = $this->target($event);
        if ($target === null) {
            return;
        }
        [$entity, $entityId, $tag] = $target;

        if (!$tag->isEnabledIn($this->settings->forConnection($event->connectionId)->eventTags)) {
            return;
        }
        if ($tag === EventTag::FirstOrder && $this->store->orderCount($event->connectionId, $entityId) !== 1) {
            return;
        }

        $this->store->add($event->connectionId, $entity, $entityId, $tag, new \DateTimeImmutable());
    }

    /**
     * @return array{SyncEntity, string, EventTag}|null
     */
    private function target(BusinessEventOccurred $event): ?array
    {
        $customerId = $event->data['customerId'] ?? null;

        return match (true) {
            $event->event === BusinessEvent::CustomerRegistered => [SyncEntity::Customer, $event->subjectId, EventTag::Registered],
            $event->event === BusinessEvent::OrderPlaced && \is_string($customerId) && $customerId !== '' => [SyncEntity::Customer, strtolower($customerId), EventTag::FirstOrder],
            $event->event === BusinessEvent::NewsletterConfirmed,
            $event->event === BusinessEvent::NewsletterRegistered && ($event->data['status'] ?? null) === 'direct' => [SyncEntity::NewsletterRecipient, $event->subjectId, EventTag::Newsletter],
            default => null,
        };
    }
}
