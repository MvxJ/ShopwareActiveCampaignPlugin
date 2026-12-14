<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Write;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionStatus;
use Mvx\ActiveCampaign\Log\LogCategory;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Marks a connection as having invalid credentials when ActiveCampaign rejects its API key
 * (HTTP 401/403) during sync. The status is set once (later failures change nothing) and is reset
 * by the next successful connection test (ConnectionTestRunner).
 */
final readonly class ConnectionStatusRecorder
{
    public function __construct(
        private Connection $connection,
        private ConnectionResolver $resolver,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return bool whether the status changed
     */
    public function markInvalidCredentials(string $connectionId, string $reason): bool
    {
        if (!Uuid::isValid($connectionId)) {
            return false;
        }

        $changed = (int) $this->connection->executeStatement(
            'UPDATE `activecampaign_connection` SET `status` = :status, `last_test_error` = :reason, `updated_at` = :now
             WHERE `id` = :id AND `status` <> :status',
            [
                'status' => ConnectionStatus::InvalidCredentials->value,
                'reason' => mb_substr($reason, 0, 1024),
                'now' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v'),
                'id' => Uuid::fromHexToBytes($connectionId),
            ],
        ) > 0;

        if ($changed) {
            $this->resolver->reset();
            $this->logger->error('ActiveCampaign rejected the API key; the connection is marked as invalid', [
                'category' => LogCategory::Auth->value,
                'code' => ConnectionStatus::InvalidCredentials->value,
                'connectionId' => strtolower($connectionId),
            ]);
        }

        return $changed;
    }
}
