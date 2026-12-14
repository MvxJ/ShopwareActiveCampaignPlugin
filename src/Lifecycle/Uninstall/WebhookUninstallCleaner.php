<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Lifecycle\Uninstall;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\ActiveCampaignClientFactory;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionCredentialsProvider;
use Mvx\ActiveCampaign\Connection\Removal\WebhookCleanup;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

/**
 * Remote cleaner: deletes the webhooks every connection registered in ActiveCampaign, because the
 * endpoint disappears with the plugin. Runs on every uninstall, also with "keep user data" (a
 * reinstall registers them again). Best effort: a failing connection is logged and the next one is
 * cleaned.
 */
final readonly class WebhookUninstallCleaner implements UninstallCleanerInterface
{
    public function __construct(
        private Connection $connection,
        private ConnectionCredentialsProvider $credentials,
        private ActiveCampaignClientFactory $clients,
        private LoggerInterface $logger,
    ) {
    }

    public function clean(UninstallContext $context): void
    {
        $exists = $this->connection->fetchOne(
            'SELECT 1 FROM information_schema.TABLES WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ?',
            ['activecampaign_connection'],
        );
        if ($exists === false) {
            return;
        }

        $ids = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`id`)) FROM `activecampaign_connection` WHERE `api_key_ciphertext` IS NOT NULL',
        );
        foreach (array_filter($ids, 'is_string') as $connectionId) {
            try {
                $deleted = WebhookCleanup::deleteFor($this->clients->create($this->credentials->forConnection($connectionId)), $connectionId);
                $this->logger->info('ActiveCampaign webhooks removed on uninstall', ['connectionId' => $connectionId, 'deleted' => $deleted]);
            } catch (\Throwable $e) {
                $this->logger->warning('ActiveCampaign webhooks could not be removed on uninstall: {message}', [
                    'connectionId' => $connectionId,
                    'message' => $e->getMessage(),
                ]);
            }
        }
    }

    public function getPriority(): int
    {
        return self::REMOTE_PRIORITY;
    }
}
