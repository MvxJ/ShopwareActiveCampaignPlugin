<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Sync\Engine;

use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Engine\FailedSyncRetrier;
use Mvx\ActiveCampaign\Sync\Engine\FailureClassifier;
use Mvx\ActiveCampaign\Sync\Engine\FailureRecorder;
use Mvx\ActiveCampaign\Sync\Engine\RecordLock;
use Mvx\ActiveCampaign\Sync\Engine\SyncGate;
use Mvx\ActiveCampaign\Sync\Engine\SyncProcessorRegistry;
use Mvx\ActiveCampaign\Sync\Engine\SyncRecordsHandler;
use Mvx\ActiveCampaign\Sync\Engine\SyncRetryPolicy;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\PayloadHasher;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Runs the sync engine with FakeContactProcessor: messages are dispatched through the real bus to
 * the in-memory transports of the test environment and handled by runQueue(), which ignores delays.
 */
trait EngineTestBehaviour
{
    private FakeContactProcessor $processor;

    /** Set to run the engine with a batch writer instead of FakeContactWriter. */
    private ?FakeBatchContactWriter $batchWriter = null;

    /** @var array<string, int> number of handled envelopes per transport */
    private array $cursors = [];

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = static::getContainer()->get($id);
        static::assertInstanceOf($id, $service);

        return $service;
    }

    private function transport(string $name = QueueName::LIVE): InMemoryTransport
    {
        $transport = static::getContainer()->get('messenger.transport.' . $name);
        static::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }

    private function resetQueues(): void
    {
        foreach (QueueName::ALL as $name) {
            $this->transport($name)->reset();
            $this->cursors[$name] = 0;
        }
    }

    /**
     * Envelopes sent to the transport and not handled yet, including delayed ones.
     *
     * @return list<Envelope>
     */
    private function queued(string $name = QueueName::LIVE): array
    {
        return \array_slice(array_values([...$this->transport($name)->getSent()]), $this->cursors[$name] ?? 0);
    }

    private function payloadFactory(): PayloadFactory
    {
        $dispatcher = static::getContainer()->get('event_dispatcher');
        static::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return new PayloadFactory(new SyncProcessorRegistry([$this->processor], [new FakeContactWriter($this->processor)]), $dispatcher, $this->service(PayloadHasher::class));
    }

    private function handler(): SyncRecordsHandler
    {
        $registry = $this->batchWriter === null
            ? new SyncProcessorRegistry([$this->processor], [new FakeContactWriter($this->processor)])
            : new SyncProcessorRegistry([$this->processor], [], [], [$this->batchWriter]);
        $logger = new NullLogger();

        return new SyncRecordsHandler(
            $this->service(ConnectionResolver::class),
            $this->service(ConnectionClientProvider::class),
            $this->payloadFactory(),
            $registry,
            new SyncGate($this->service(ModuleConfig::class), $this->service(ConnectionResolver::class)),
            $this->service(SyncStateStore::class),
            new FailureClassifier(),
            $this->service(FailureRecorder::class),
            $this->service(SyncRetryPolicy::class),
            $this->service(RecordLock::class),
            $this->service(SyncDispatcher::class),
            $logger,
            5,
        );
    }

    private function dispatcher(): SyncDispatcher
    {
        return $this->service(SyncDispatcher::class);
    }

    private function retrier(): FailedSyncRetrier
    {
        return $this->service(FailedSyncRetrier::class);
    }

    /**
     * Handles queued sync messages (live and bulk) until both queues are empty, or $limit messages.
     *
     * @return int number of messages handled
     */
    private function runQueue(?int $limit = null): int
    {
        $handler = $this->handler();
        $handled = 0;
        while ($handled < ($limit ?? 50)) {
            $envelope = null;
            foreach (QueueName::ALL as $name) {
                $envelope = $this->queued($name)[0] ?? null;
                if ($envelope !== null) {
                    $this->cursors[$name] = ($this->cursors[$name] ?? 0) + 1;

                    break;
                }
            }
            if ($envelope === null) {
                return $handled;
            }

            $message = $envelope->getMessage();
            static::assertInstanceOf(AbstractSyncRecordsMessage::class, $message);
            $handler($message);
            ++$handled;
        }

        if ($limit === null) {
            static::fail('The queue did not drain.');
        }

        return $handled;
    }
}
