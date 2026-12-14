<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Subscriber\BusinessEvent;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Used by the Shopware event subscribers: gate, then BusinessEventOccurred. Errors of the gate and
 * of the reactions are logged and never break registration, checkout or the administration; only
 * when they left the shop's database transaction rollback-only the error is rethrown, because the
 * shop could not commit it anyway.
 */
final readonly class BusinessEventPublisher
{
    public function __construct(
        private BusinessEventGate $gate,
        private EventDispatcherInterface $dispatcher,
        private Connection $connection,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, scalar|null> $data
     */
    public function publish(
        BusinessEvent $event,
        string $salesChannelId,
        SyncEntity $subject,
        string $subjectId,
        array $data,
        Context $context,
    ): ?BusinessEventOccurred {
        try {
            $connection = $this->gate->connectionFor($event, $salesChannelId, $context);
            if ($connection === null) {
                return null;
            }

            $occurred = new BusinessEventOccurred($event, strtolower($salesChannelId), $connection->getId(), $subject, strtolower($subjectId), $data, $context);
            $this->dispatcher->dispatch($occurred);

            return $occurred;
        } catch (\Throwable $e) {
            if ($this->connection->isTransactionActive() && $this->connection->isRollbackOnly()) {
                throw $e;
            }

            $this->logger->error('Business event {event} could not be handled: {message}', [
                'event' => $event->value,
                'subject' => $subject->value,
                'subjectId' => $subjectId,
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);

            return null;
        }
    }
}
