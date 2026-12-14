<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Queue;

use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookEventStore;

/**
 * Queues stored webhook events again whose message was lost (still received after two minutes).
 * Run by the sync retry task; ActiveCampaign never retries a delivery, so the inbox is the only copy.
 */
final readonly class WebhookEventRequeuer
{
    public const LOST_AFTER_SECONDS = 120;
    private const BATCH = 500;

    public function __construct(
        private WebhookEventStore $store,
        private SyncDispatcher $dispatcher,
    ) {
    }

    public function run(\DateTimeImmutable $now): int
    {
        $events = $this->store->findStaleReceived($now->modify('-' . self::LOST_AFTER_SECONDS . ' seconds'), self::BATCH);
        foreach ($events as $event) {
            $this->dispatcher->dispatch(new ProcessWebhookEventMessage($event['connectionId'], $event['id']));
        }

        return \count($events);
    }
}
