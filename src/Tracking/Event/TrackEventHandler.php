<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Event;

use Mvx\ActiveCampaign\Api\EventTracking\EventTrackingClient;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Secret\ConnectionSecretStore;
use Mvx\ActiveCampaign\Connection\Secret\SecretField;
use Mvx\ActiveCampaign\Connection\Secret\SecretUnreadableException;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Sends one tracked event. Temporary errors are retried by the OperationRetrier; events older than
 * a day are dropped, because ActiveCampaign dates an event at its delivery.
 */
#[AsMessageHandler]
final readonly class TrackEventHandler
{
    public const MAX_AGE_SECONDS = 86400;

    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionSecretStore $secrets,
        private EventTrackingClient $client,
        private OperationRetrier $retrier,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(TrackEventMessage $message): void
    {
        if ($this->clock->now()->getTimestamp() - $message->occurredAt > self::MAX_AGE_SECONDS) {
            $this->logger->info('Tracked event dropped: older than a day', ['connectionId' => $message->connectionId, 'event' => $message->event]);

            return;
        }

        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection) || !EventTracker::isConfigured($connection)) {
            return;
        }

        try {
            $eventKey = $this->secrets->read($connection->getId(), SecretField::EventKey);
        } catch (SecretUnreadableException) {
            $eventKey = null;
        }
        if ($eventKey === null) {
            $this->logger->warning('Tracked event dropped: the event key can not be read', ['connectionId' => $message->connectionId]);

            return;
        }

        $actid = (string) $connection->getTrackingAccountId();
        $this->retrier->run($message, fn () => $this->client->track($actid, $eventKey, $message->event, $message->eventData, $message->email));
    }
}
