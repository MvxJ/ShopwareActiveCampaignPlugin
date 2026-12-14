<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Setup;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Metadata\RefreshMetadataMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Queues the metadata refresh (which runs the tracking setup) of connections with site or event
 * tracking when their tracking options, sales channels or the channels' domains change, so new
 * domains are whitelisted and new event names registered without waiting for the hourly task.
 */
final readonly class TrackingSetupTrigger implements EventSubscriberInterface
{
    private const CONNECTION_FIELDS = ['moduleToggles', 'eventToggles', 'customTrackingEvents', 'trackingAccountId'];

    public function __construct(
        private ConnectionResolver $resolver,
        private TrackingHosts $hosts,
        private SyncDispatcher $dispatcher,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'activecampaign_connection.written' => 'onConnectionWritten',
            'activecampaign_connection_sales_channel.written' => 'onAssignmentWritten',
            'sales_channel_domain.written' => 'onDomainWritten',
        ];
    }

    public function onConnectionWritten(EntityWrittenEvent $event): void
    {
        $ids = [];
        foreach ($event->getWriteResults() as $result) {
            if (array_intersect(self::CONNECTION_FIELDS, array_keys($result->getPayload())) !== [] && \is_string($result->getPrimaryKey())) {
                $ids[] = $result->getPrimaryKey();
            }
        }
        $this->queue($ids, $event->getContext());
    }

    public function onAssignmentWritten(EntityWrittenEvent $event): void
    {
        $ids = [];
        foreach ($event->getWriteResults() as $result) {
            $connectionId = $result->getPayload()['connectionId'] ?? null;
            if (\is_string($connectionId)) {
                $ids[] = $connectionId;
            }
        }
        $this->queue($ids, $event->getContext());
    }

    public function onDomainWritten(EntityWrittenEvent $event): void
    {
        $salesChannelIds = [];
        foreach ($event->getWriteResults() as $result) {
            $salesChannelId = $result->getPayload()['salesChannelId'] ?? null;
            if (\is_string($salesChannelId)) {
                $salesChannelIds[] = $salesChannelId;
            }
        }
        $this->queue($this->hosts->connectionsOfSalesChannels(array_values(array_unique($salesChannelIds))), $event->getContext());
    }

    /**
     * @param list<string> $connectionIds
     */
    public function queue(array $connectionIds, Context $context): int
    {
        $queued = 0;
        foreach (array_unique(array_map(strtolower(...), $connectionIds)) as $connectionId) {
            $connection = $this->resolver->get($connectionId, $context);
            if ($connection === null || !ConnectionResolver::isUsable($connection)
                || (!ConnectionModuleGate::allows($connection, Module::SiteTracking) && !ConnectionModuleGate::allows($connection, Module::EventTracking))) {
                continue;
            }
            $this->dispatcher->dispatch(new RefreshMetadataMessage($connectionId));
            ++$queued;
        }

        return $queued;
    }
}
