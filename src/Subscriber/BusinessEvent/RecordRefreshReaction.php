<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Subscriber\BusinessEvent;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Indexer\RootIdResolver;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Re-syncs the records an event changed right away on the live lane, through the same path as the
 * indexers (RecordChangeProcessor: module gate, payload hash, sync state, message). The indexers
 * see the same writes, but run later when Shopware queues the indexing (Store API writes, imports,
 * use-queue-indexing). The second of both paths finds the change queued or unchanged and sends
 * nothing, so an event never causes a second message or API call.
 */
final readonly class RecordRefreshReaction implements EventSubscriberInterface
{
    public function __construct(
        private RecordChangeProcessor $processor,
        private RootIdResolver $roots,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [BusinessEventOccurred::class => 'refresh'];
    }

    public function refresh(BusinessEventOccurred $event): void
    {
        foreach ($this->targets($event) as [$entity, $ids]) {
            if ($ids !== []) {
                $this->processor->process($entity, $ids, Lane::Live);
            }
        }
    }

    /**
     * @return list<array{SyncEntity, list<string>}>
     */
    private function targets(BusinessEventOccurred $event): array
    {
        return match ($event->event) {
            BusinessEvent::CustomerRegistered, BusinessEvent::CustomerGroupDecided => [[SyncEntity::Customer, [$event->subjectId]]],
            BusinessEvent::NewsletterRegistered, BusinessEvent::NewsletterConfirmed, BusinessEvent::NewsletterUnsubscribed => $this->newsletterTargets($event->subjectId),
            BusinessEvent::OrderPlaced => [
                [SyncEntity::Order, [$event->subjectId]],
                [SyncEntity::Customer, \is_string($event->data['customerId'] ?? null) ? [strtolower($event->data['customerId'])] : []],
            ],
            BusinessEvent::OrderStateChanged, BusinessEvent::OrderPaymentStateChanged, BusinessEvent::OrderDeliveryStateChanged => [[SyncEntity::Order, [$event->subjectId]]],
            // behavioural events change no record
            BusinessEvent::ProductViewed, BusinessEvent::CategoryViewed, BusinessEvent::Search, BusinessEvent::AddedToCart,
            BusinessEvent::WishlistAdded, BusinessEvent::ReviewSubmitted, BusinessEvent::CheckoutStarted, BusinessEvent::CustomerLoggedIn => [],
        };
    }

    /**
     * A recipient with a customer account in the same sales channel is the customer's contact (as
     * in the contact indexer).
     *
     * @return list<array{SyncEntity, list<string>}>
     */
    private function newsletterTargets(string $recipientId): array
    {
        $split = $this->roots->newsletterRecipients([$recipientId]);

        return [[SyncEntity::Customer, $split['customers']], [SyncEntity::NewsletterRecipient, $split['recipients']]];
    }
}
