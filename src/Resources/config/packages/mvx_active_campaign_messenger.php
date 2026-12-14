<?php

declare(strict_types=1);

use Mvx\ActiveCampaign\Sync\Queue\ActiveCampaignMessageInterface;
use Mvx\ActiveCampaign\Sync\Queue\BulkImportStatusMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkLaneMessageInterface;
use Mvx\ActiveCampaign\Sync\Queue\BulkSyncMessage;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * Messenger transports of the plugin. Transports, routing and the admin worker are configuration of
 * the framework and shopware bundles, so they cannot be set in services.php.
 *
 * - activecampaign: live changes; activecampaign_bulk: reindex and bulk imports. A long bulk run
 *   (100k records at 4 requests per second take hours) never blocks the core async queue or live
 *   changes. Consume live before bulk: messenger:consume activecampaign activecampaign_bulk
 * - Persistent by default (doctrine, table messenger_messages): a restarted worker loses nothing.
 *   Use Redis or AMQP by setting MVX_ACTIVE_CAMPAIGN_MESSENGER_DSN / ..._BULK_DSN.
 * - Messenger retries only unexpected infrastructure errors (database down, deadlock), then the
 *   message goes to the failure transport. ActiveCampaign errors are handled by the sync engine.
 * - The routing overwrite matches by interface (instanceof) and replaces the core route of
 *   AsyncMessageInterface, so every message goes to exactly one transport.
 */
return static function (ContainerConfigurator $configurator): void {
    $configurator->parameters()
        ->set('env(MVX_ACTIVE_CAMPAIGN_MESSENGER_DSN)', 'doctrine://default?queue_name=' . QueueName::LIVE . '&auto_setup=false')
        ->set('env(MVX_ACTIVE_CAMPAIGN_MESSENGER_BULK_DSN)', 'doctrine://default?queue_name=' . QueueName::BULK . '&auto_setup=false');

    $retry = ['max_retries' => 3, 'delay' => 10000, 'multiplier' => 3, 'max_delay' => 0];

    $configurator->extension('framework', [
        'messenger' => [
            'transports' => [
                QueueName::LIVE => ['dsn' => '%env(MVX_ACTIVE_CAMPAIGN_MESSENGER_DSN)%', 'retry_strategy' => $retry],
                QueueName::BULK => ['dsn' => '%env(MVX_ACTIVE_CAMPAIGN_MESSENGER_BULK_DSN)%', 'retry_strategy' => $retry],
            ],
        ],
    ]);

    $configurator->extension('shopware', [
        'messenger' => [
            'routing_overwrite' => [
                // Exact classes are matched first. SyncDispatcher also sends bulk lane record messages to the bulk transport.
                BulkSyncMessage::class => QueueName::BULK,
                BulkImportStatusMessage::class => QueueName::BULK,
                BulkLaneMessageInterface::class => QueueName::BULK,
                ActiveCampaignMessageInterface::class => QueueName::LIVE,
            ],
        ],
        // Shops without a CLI worker (development, small shops) process the plugin queues in the
        // administration worker.
        'admin_worker' => [
            'transports' => QueueName::ALL,
        ],
    ]);
};
