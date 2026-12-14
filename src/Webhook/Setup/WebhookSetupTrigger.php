<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Setup;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Metadata\RefreshMetadataMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Shopware\Core\System\SystemConfig\Event\SystemConfigChangedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Queues the metadata refresh (which registers, updates or deletes the webhook) when a connection's
 * name, switch or modules, its sales channels or the webhook settings change, instead of waiting for
 * the hourly task. Connections without webhooks and without a registered webhook are skipped.
 */
final readonly class WebhookSetupTrigger implements EventSubscriberInterface
{
    private const CONNECTION_FIELDS = ['name', 'active', 'moduleToggles'];
    private const CONFIG_KEYS = [ConfigKey::WEBHOOK_BASE_URL, ConfigKey::PREFIX . 'webhooks', ConfigKey::PREFIX . 'crm'];

    public function __construct(
        private ConnectionResolver $resolver,
        private SyncDispatcher $dispatcher,
        private Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'activecampaign_connection.written' => 'onConnectionWritten',
            'activecampaign_connection_sales_channel.written' => 'onAssignmentWritten',
            SystemConfigChangedEvent::class => 'onConfigChanged',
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

    public function onConfigChanged(SystemConfigChangedEvent $event): void
    {
        if (!\in_array($event->getKey(), self::CONFIG_KEYS, true)) {
            return;
        }
        try {
            $ids = $this->connection->fetchFirstColumn('SELECT LOWER(HEX(`id`)) FROM `activecampaign_connection` WHERE `active` = 1');
        } catch (TableNotFoundException) {
            // full uninstall: the configuration is removed after the tables
            return;
        }
        $this->queue(array_values(array_filter($ids, 'is_string')), Context::createCLIContext());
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
                || (!ConnectionModuleGate::allows($connection, Module::Webhooks) && ($connection->getWebhookSetup()['webhookId'] ?? null) === null)) {
                continue;
            }
            $this->dispatcher->dispatch(new RefreshMetadataMessage($connectionId));
            ++$queued;
        }

        return $queued;
    }
}
