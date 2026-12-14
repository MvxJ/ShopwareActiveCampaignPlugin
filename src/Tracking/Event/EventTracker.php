<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Event;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Shopware\Core\Framework\Context;
use Symfony\Component\Clock\ClockInterface;

/**
 * Queues a tracked event when event tracking runs for the sales channel (module gate) and the
 * connection has a tracking account id (actid) and an event key. Constant work, no API call.
 * The caller has checked the visitor's consent.
 */
final readonly class EventTracker
{
    public function __construct(
        private ConnectionModuleGate $gate,
        private SyncDispatcher $dispatcher,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param string|null $connectionId the connection the event was gated for; another connection is not used
     */
    public function track(string $salesChannelId, ?string $connectionId, string $event, string $email, ?string $eventData, Context $context): bool
    {
        $connection = $this->connectionFor($salesChannelId, $context);
        if ($connection === null || ($connectionId !== null && $connection->getId() !== $connectionId) || trim($email) === '') {
            return false;
        }

        $this->dispatcher->dispatch(new TrackEventMessage(
            $connection->getId(),
            $event,
            mb_strtolower(trim($email)),
            $eventData,
            $this->clock->now()->getTimestamp(),
        ));

        return true;
    }

    public function connectionFor(string $salesChannelId, Context $context): ?ConnectionEntity
    {
        $connection = $this->gate->connectionFor(Module::EventTracking, strtolower($salesChannelId), $context);

        return $connection !== null && self::isConfigured($connection) ? $connection : null;
    }

    public static function isConfigured(ConnectionEntity $connection): bool
    {
        return ($connection->getTrackingAccountId() ?? '') !== '' && $connection->getEventKeyHint() !== null;
    }
}
