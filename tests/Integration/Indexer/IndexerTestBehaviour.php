<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Indexer;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Indexer\ChannelConnectionMap;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkSyncMessage;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\Queue\SyncContactMessage;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Tests\Integration\Connection\FakeActiveCampaign;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexerRegistry;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexingMessage;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\MessageQueue\IterateEntityIndexerMessage;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\TransportInterface;

/**
 * A connection for the default test sales channel with every sync module on, the test payload
 * builders enabled and helpers for the queues. Use with IntegrationTestBehaviour,
 * ConnectionTestBehaviour and SyncTestBehaviour.
 */
trait IndexerTestBehaviour
{
    private const TOKEN = 'token-of-the-indexer-account-000';

    private FakeActiveCampaign $activeCampaign;

    private string $connectionId;

    /**
     * @param list<string> $salesChannelIds
     */
    private function setUpIndexing(array $salesChannelIds, bool $allModules = true): void
    {
        $host = 'indexer-' . substr(Uuid::randomHex(), 0, 12) . '.api-us1.com';
        $this->activeCampaign = FakeActiveCampaign::install(static::getContainer())->account($host, self::TOKEN);

        $config = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $config);
        foreach ([Module::Contacts, Module::DeepData, Module::ProductCatalog] as $module) {
            $config->set($module->configKey(), $module === Module::Contacts || $allModules);
        }

        $this->connectionId = $this->saveConnection(['apiUrl' => 'https://' . $host, 'apiKey' => self::TOKEN, 'salesChannelIds' => $salesChannelIds]);
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'deepData' => $allModules, 'productCatalog' => $allModules]);

        TestPayloadBuilder::reset(true);
        $this->resetIndexing();
        $this->activeCampaign->requests = [];
    }

    private function tearDownIndexing(): void
    {
        TestPayloadBuilder::reset();
        $this->resetIndexing();
    }

    /**
     * @param array<string, bool> $toggles
     */
    private function setModuleToggles(string $connectionId, array $toggles): void
    {
        $this->db()->executeStatement(
            'UPDATE `activecampaign_connection` SET `module_toggles` = ? WHERE `id` = ?',
            [json_encode($toggles, \JSON_THROW_ON_ERROR), Uuid::fromHexToBytes($connectionId)],
        );
        $this->resetConnections();
    }

    private function resetConnections(): void
    {
        foreach ([ConnectionResolver::class, ChannelConnectionMap::class] as $id) {
            $service = static::getContainer()->get($id);
            static::assertTrue($service instanceof ConnectionResolver || $service instanceof ChannelConnectionMap);
            $service->reset();
        }
    }

    private function resetIndexing(): void
    {
        $this->resetConnections();
        foreach (QueueName::ALL as $name) {
            $this->memoryTransport($name)->reset();
        }
        $this->drainCoreQueue();
    }

    private function processor(): RecordChangeProcessor
    {
        $processor = static::getContainer()->get(RecordChangeProcessor::class);
        static::assertInstanceOf(RecordChangeProcessor::class, $processor);

        return $processor;
    }

    private function registry(): EntityIndexerRegistry
    {
        $registry = static::getContainer()->get(EntityIndexerRegistry::class);
        static::assertInstanceOf(EntityIndexerRegistry::class, $registry);

        return $registry;
    }

    private function memoryTransport(string $name): InMemoryTransport
    {
        $transport = static::getContainer()->get('messenger.transport.' . $name);
        static::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }

    /**
     * Sync messages sent so far (live or bulk transport), optionally of one class only. Bulk
     * messages of contacts count as the contact record messages of their ids (50 per message).
     *
     * @param class-string<AbstractSyncRecordsMessage>|null $class
     *
     * @return list<AbstractSyncRecordsMessage>
     */
    private function syncMessages(string $name = QueueName::LIVE, ?string $class = null): array
    {
        $messages = [];
        foreach ($this->memoryTransport($name)->getSent() as $envelope) {
            $message = $envelope->getMessage();
            if ($message instanceof BulkSyncMessage && $message->remoteType === RemoteType::Contact) {
                // contacts have a bulk writer: seen here as the record messages it replaces
                foreach (array_chunk($message->entityIds, AbstractSyncRecordsMessage::MAX_IDS) as $ids) {
                    $message = new SyncContactMessage($message->connectionId, $message->entity, $ids, Lane::Bulk);
                    if ($class === null || $message instanceof $class) {
                        $messages[] = $message;
                    }
                }

                continue;
            }
            if ($message instanceof AbstractSyncRecordsMessage && ($class === null || $message instanceof $class)) {
                $messages[] = $message;
            }
        }

        return $messages;
    }

    /**
     * @param list<AbstractSyncRecordsMessage> $messages
     *
     * @return list<string>
     */
    private static function idsOf(array $messages): array
    {
        $ids = [];
        foreach ($messages as $message) {
            array_push($ids, ...$message->entityIds);
        }

        return $ids;
    }

    /**
     * Runs the indexing messages of the plugin's indexers that went to the core queue (forced
     * queue, use-queue-indexing, reindex) and drops the others.
     *
     * @return list<object> the plugin's indexing messages that were run
     */
    private function drainCoreQueue(): array
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        static::assertInstanceOf(TransportInterface::class, $transport);

        $handled = [];
        for ($i = 0; $i < 1000; ++$i) {
            /** @var list<Envelope> $envelopes */
            $envelopes = [...$transport->get()];
            if ($envelopes === []) {
                break;
            }
            foreach ($envelopes as $envelope) {
                $message = $envelope->getMessage();
                $transport->ack($envelope);
                if (($message instanceof EntityIndexingMessage || $message instanceof IterateEntityIndexerMessage)
                    && str_starts_with($message->getIndexer(), 'activecampaign.')) {
                    $handled[] = $message;
                    $this->registry()->__invoke($message);
                }
            }
        }

        return $handled;
    }

    private function queryCount(): int
    {
        $row = $this->db()->fetchAssociative("SHOW SESSION STATUS LIKE 'Questions'");
        static::assertIsArray($row);

        static::assertIsNumeric($row['Value']);

        return (int) $row['Value'];
    }
}
