<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Event;

use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Mvx\ActiveCampaign\Webhook\Event\ActiveCampaignWebhookReceivedEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Turns deal_update webhooks into ActiveCampaignDealUpdatedEvent, with the order of the deal when
 * the plugin created it (sync state of remote type deal). Our own writes use the `api` source,
 * which is never registered, so they cause no event.
 */
final readonly class DealWebhookSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private SyncStateStore $store,
        private EventDispatcherInterface $dispatcher,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ActiveCampaignWebhookReceivedEvent::class => 'onWebhook'];
    }

    public function onWebhook(ActiveCampaignWebhookReceivedEvent $event): void
    {
        if ($event->type !== 'deal_update') {
            return;
        }
        $deal = \is_array($event->data['deal'] ?? null) ? $event->data['deal'] : [];
        $dealId = self::str($deal, 'id');
        if ($dealId === null) {
            return;
        }

        $this->dispatcher->dispatch(new ActiveCampaignDealUpdatedEvent(
            $event->connectionId,
            $dealId,
            $this->orderOf($event->connectionId, $dealId),
            self::str($deal, 'stageid') ?? self::str($deal, 'stage'),
            self::str($deal, 'pipelineid') ?? self::str($deal, 'pipeline'),
            self::str($deal, 'status'),
            $event->context,
        ));
    }

    public function orderOf(string $connectionId, string $dealId): ?string
    {
        foreach ($this->store->findByRemoteId($connectionId, RemoteType::Deal, $dealId) as $state) {
            if ($state->entity === SyncEntity::Order) {
                return $state->entityId;
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $data
     */
    private static function str(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return \is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
