<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

use Doctrine\DBAL\Connection;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * Depth of the plugin transports (and the core failure transport) and the age of the oldest message
 * that is waiting to be consumed. The age is only known for doctrine transports whose queue name is
 * the transport name (the default); Redis, AMQP and in-memory transports report null (unknown).
 */
final readonly class QueueInspector
{
    public const TRANSPORTS = [QueueName::LIVE, QueueName::BULK, 'failed'];
    private const MESSAGE_TABLE = 'messenger_messages';

    public function __construct(
        private Connection $connection,
        #[Autowire(service: 'messenger.receiver_locator')]
        private ContainerInterface $receivers,
    ) {
    }

    /**
     * @return array<string, int|null> message count per transport, null when a transport cannot count
     */
    public function depths(): array
    {
        $depths = [];
        foreach (self::TRANSPORTS as $name) {
            $depths[$name] = $this->depth($name);
        }

        return $depths;
    }

    /**
     * @return array<string, array{depth: int|null, oldestAgeSeconds: int|null}>
     */
    public function inspect(\DateTimeImmutable $now): array
    {
        $result = [];
        foreach (self::TRANSPORTS as $name) {
            $result[$name] = [
                'depth' => $this->depth($name),
                // messages in the failure transport wait for a human, not for a worker
                'oldestAgeSeconds' => $name === 'failed' ? null : $this->oldestAge($name, $now),
            ];
        }

        return $result;
    }

    public function depth(string $name): ?int
    {
        try {
            $receiver = $this->receivers->has($name) ? $this->receivers->get($name) : null;

            return $receiver instanceof MessageCountAwareInterface ? $receiver->getMessageCount() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Seconds since the oldest message of the transport became available to the workers (0 when the
     * queue is empty), null when the transport is not a doctrine transport.
     */
    public function oldestAge(string $name, \DateTimeImmutable $now): ?int
    {
        try {
            if (!$this->receivers->has($name) || !$this->receivers->get($name) instanceof DoctrineTransport) {
                return null;
            }
            $utcNow = $now->setTimezone(new \DateTimeZone('UTC'));
            $oldest = $this->connection->fetchOne(
                'SELECT MIN(`available_at`) FROM `' . self::MESSAGE_TABLE . '` WHERE `queue_name` = :queue AND `delivered_at` IS NULL AND `available_at` <= :now',
                ['queue' => $name, 'now' => $utcNow->format('Y-m-d H:i:s')],
            );
        } catch (\Throwable) {
            return null;
        }
        if (!\is_string($oldest)) {
            return 0;
        }

        return max(0, $utcNow->getTimestamp() - (new \DateTimeImmutable($oldest, new \DateTimeZone('UTC')))->getTimestamp());
    }
}
