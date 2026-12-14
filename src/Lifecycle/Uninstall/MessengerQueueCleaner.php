<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Lifecycle\Uninstall;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

/**
 * Removes the plugin's messages from the doctrine transport table: everything queued on the plugin
 * transports and the plugin's messages in the failure transport. Queues on other transports (Redis,
 * AMQP) cannot be reached from here; after uninstall a worker drops their messages because the
 * classes no longer exist.
 */
final readonly class MessengerQueueCleaner implements UninstallCleanerInterface
{
    public const TABLE = 'messenger_messages';
    /** Same names as Sync\Queue\QueueName (the plugin's classes may not be loadable here). */
    public const QUEUES = ['activecampaign', 'activecampaign_bulk'];
    /**
     * LIKE pattern for the plugin's message classes in the headers (JSON serializer: "type") or the
     * body (PHP serializer) of an envelope. JSON escapes the namespace separator as \\.
     */
    public const CLASS_PATTERNS = ['%Mvx\\\\\\\\ActiveCampaign\\\\\\\\%', '%Mvx\\\\ActiveCampaign\\\\%'];

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function clean(UninstallContext $context): void
    {
        if (!$this->connection->createSchemaManager()->tablesExist([self::TABLE])) {
            return;
        }

        $this->connection->executeStatement(
            'DELETE FROM `' . self::TABLE . '` WHERE `queue_name` IN (:queues)',
            ['queues' => self::QUEUES],
            ['queues' => ArrayParameterType::STRING],
        );

        foreach (self::CLASS_PATTERNS as $pattern) {
            $this->connection->executeStatement(
                'DELETE FROM `' . self::TABLE . '` WHERE `queue_name` = :failed AND (`headers` LIKE :pattern OR `body` LIKE :pattern)',
                ['failed' => 'failed', 'pattern' => $pattern],
            );
        }
    }

    public function getPriority(): int
    {
        return -10;
    }
}
