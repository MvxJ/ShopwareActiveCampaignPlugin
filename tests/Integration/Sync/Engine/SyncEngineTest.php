<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Sync\Engine;

use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\Exception\ServerErrorException;
use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Engine\FailedSyncRetrier;
use Mvx\ActiveCampaign\Sync\Engine\RecordLock;
use Mvx\ActiveCampaign\Sync\Engine\SyncRecordsHandler;
use Mvx\ActiveCampaign\Sync\Payload\ActiveCampaignPayloadBuiltEvent;
use Mvx\ActiveCampaign\Sync\Payload\BuiltPayload;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\Queue\SyncContactMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\ChangeDecision;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Connection\FakeActiveCampaign;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * Acceptance criteria of the queue: no HTTP in the request, ten changes give one call, failed
 * records are retried with backoff and other plugins can change the payload.
 */
#[CoversClass(SyncRecordsHandler::class)]
#[CoversClass(SyncDispatcher::class)]
#[CoversClass(FailedSyncRetrier::class)]
#[CoversClass(PayloadFactory::class)]
final class SyncEngineTest extends TestCase
{
    use ConnectionTestBehaviour;
    use EngineTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    private const TOKEN = 'token-of-the-engine-account-0000';

    private FakeActiveCampaign $activeCampaign;

    private string $host;

    private string $channel;

    private string $connectionId;

    /** @var (\Closure(ActiveCampaignPayloadBuiltEvent): void)|null */
    private ?\Closure $listener = null;

    protected function setUp(): void
    {
        // A fresh account per test: a 429 pauses the account in the shared rate limiter cache.
        $this->host = 'engine-' . substr(Uuid::randomHex(), 0, 12) . '.api-us1.com';
        $this->activeCampaign = FakeActiveCampaign::install(static::getContainer())->account($this->host, self::TOKEN);
        $this->contactSyncAnswers(200);
        // Other tests (full uninstall) may have removed the configuration defaults.
        $this->service(SystemConfigService::class)->set(Module::Contacts->configKey(), true);

        [$this->channel] = $this->salesChannelIds(1);
        $this->connectionId = $this->saveConnection(['apiUrl' => 'https://' . $this->host, 'apiKey' => self::TOKEN, 'salesChannelIds' => [$this->channel]]);
        $this->activeCampaign->requests = [];

        $this->processor = new FakeContactProcessor();
        $this->resetQueues();
    }

    protected function tearDown(): void
    {
        if ($this->listener !== null) {
            $this->eventDispatcher()->removeListener(ActiveCampaignPayloadBuiltEvent::class, $this->listener);
        }
        $this->resetQueues();
    }

    /**
     * A customer without the change the production contact indexer queued for it: these tests run
     * the engine with FakeContactProcessor only.
     */
    private function unindexedCustomerId(): string
    {
        $id = $this->newCustomerId();
        $this->db()->executeStatement('DELETE FROM `activecampaign_sync_state` WHERE `customer_id` = ?', [Uuid::fromHexToBytes($id)]);
        $this->resetQueues();

        return $id;
    }

    public function testDispatchingSendsNothingUntilTheWorkerRuns(): void
    {
        $customerId = $this->unindexedCustomerId();
        $this->processor->set($customerId, $this->channel, 'max@example.com', 'Max');

        $this->dispatcher()->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, $this->connectionId, [$customerId]);

        static::assertSame([], $this->activeCampaign->requests, 'no HTTP request while dispatching');
        $queued = $this->queued();
        static::assertCount(1, $queued);
        static::assertInstanceOf(SyncContactMessage::class, $queued[0]->getMessage());
        static::assertSame(5000, $queued[0]->last(DelayStamp::class)?->getDelay(), 'debounced');

        static::assertSame(1, $this->runQueue());
        static::assertCount(1, $this->contactSyncs());

        $state = $this->store()->find($this->contactKey($customerId));
        static::assertNotNull($state);
        static::assertSame(SyncStatus::Synced, $state->status);
        static::assertSame('42', $state->remoteId);
        static::assertSame(['listIds' => ['1']], $state->remoteRefs);
    }

    public function testTenQuickChangesResultInOneApiCall(): void
    {
        $customerId = $this->unindexedCustomerId();
        $key = $this->contactKey($customerId);

        $dispatched = 0;
        for ($change = 1; $change <= 10; ++$change) {
            $this->processor->set($customerId, $this->channel, 'max@example.com', 'Version ' . $change);
            if ($this->markPending($key)->shouldDispatch()) {
                $dispatched += $this->dispatcher()->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, $this->connectionId, [$customerId]);
            }
        }

        static::assertSame(1, $dispatched);
        static::assertCount(1, $this->queued());

        $this->runQueue();
        $syncs = $this->contactSyncs();
        static::assertCount(1, $syncs);
        static::assertStringContainsString('Version 10', (string) $syncs[0]['body']);
        static::assertSame(SyncStatus::Synced, $this->store()->find($key)?->status);
    }

    public function testChangeDuringTheSendIsSentByAFollowUpMessage(): void
    {
        $customerId = $this->unindexedCustomerId();
        $key = $this->contactKey($customerId);
        $this->processor->set($customerId, $this->channel, 'max@example.com', 'Before');
        $this->markPending($key);
        $this->dispatcher()->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, $this->connectionId, [$customerId]);

        $this->processor->beforeWrite = function (SyncStateKey $key): void {
            $this->processor->beforeWrite = null;
            $this->processor->set($key->entityId, $this->channel, 'max@example.com', 'After');
            static::assertSame(ChangeDecision::Coalesced, $this->markPending($key));
        };

        static::assertSame(2, $this->runQueue(), 'the change during the send needs a follow-up message');
        $syncs = $this->contactSyncs();
        static::assertCount(2, $syncs);
        static::assertStringContainsString('After', (string) $syncs[1]['body']);
        static::assertSame(SyncStatus::Synced, $this->store()->find($key)?->status);
    }

    public function testServerErrorIsRetriedByTheTaskWithBackoff(): void
    {
        $customerId = $this->unindexedCustomerId();
        $key = $this->contactKey($customerId);
        $this->processor->set($customerId, $this->channel, 'max@example.com', 'Max');
        $this->contactSyncAnswers(503);

        $before = new \DateTimeImmutable();
        $this->dispatcher()->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, $this->connectionId, [$customerId]);
        $this->runQueue();

        $state = $this->store()->find($key);
        static::assertNotNull($state);
        static::assertSame(SyncStatus::Failed, $state->status);
        static::assertSame(1, $state->attempts);
        static::assertSame('http_503', $state->lastErrorCode);
        static::assertNotNull($state->nextAttemptAt);
        $delay = $state->nextAttemptAt->getTimestamp() - $before->getTimestamp();
        static::assertGreaterThanOrEqual(53, $delay, 'first backoff is 60 s - 10 %');
        static::assertLessThanOrEqual(67, $delay);

        static::assertSame([], $this->queued(), 'failed records are not requeued by the handler');
        $this->retrier()->run(new \DateTimeImmutable('+30 seconds'));
        static::assertSame([], $this->queued(), 'not due yet');

        $this->contactSyncAnswers(200);
        $this->retrier()->run(new \DateTimeImmutable('+2 minutes'));
        static::assertSame(1, $this->runQueue());

        $state = $this->store()->find($key);
        static::assertNotNull($state);
        static::assertSame(SyncStatus::Synced, $state->status);
        static::assertSame(0, $state->attempts);
        static::assertNull($state->nextAttemptAt);
    }

    public function testRecordIsGivenUpAfterSixFailures(): void
    {
        $customerId = $this->unindexedCustomerId();
        $key = $this->contactKey($customerId);
        $this->processor->set($customerId, $this->channel, 'max@example.com', 'Max');
        $this->processor->errors[$customerId] = new ServerErrorException('Service unavailable', 503);

        $this->dispatcher()->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, $this->connectionId, [$customerId]);
        $this->runQueue();
        for ($retry = 1; $retry <= 6; ++$retry) {
            $this->retrier()->run(new \DateTimeImmutable('+2 days'));
            $this->runQueue();
        }

        $state = $this->store()->find($key);
        static::assertNotNull($state);
        static::assertSame(SyncStatus::Failed, $state->status);
        static::assertSame(6, $state->attempts);
        static::assertNull($state->nextAttemptAt, 'given up');
        static::assertSame(6, $this->processor->writes);

        // Manual retry of given-up records (administration, command line) starts again.
        unset($this->processor->errors[$customerId]);
        static::assertSame(1, $this->retrier()->retry($this->connectionId, SyncEntity::Customer, true, new \DateTimeImmutable()));
        $this->runQueue();
        static::assertSame(SyncStatus::Synced, $this->store()->find($key)?->status);
    }

    public function testValidationErrorIsGivenUpImmediately(): void
    {
        $customerId = $this->unindexedCustomerId();
        $this->processor->set($customerId, $this->channel, 'not-an-email', 'Max');
        $this->contactSyncAnswers(422);

        $this->dispatcher()->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, $this->connectionId, [$customerId]);
        $this->runQueue();

        $state = $this->store()->find($this->contactKey($customerId));
        static::assertNotNull($state);
        static::assertSame(SyncStatus::Failed, $state->status);
        static::assertSame('http_422', $state->lastErrorCode);
        static::assertSame(1, $state->attempts);
        static::assertNull($state->nextAttemptAt);
    }

    public function testRateLimitRequeuesTheRemainingRecordsAfterRetryAfter(): void
    {
        $first = $this->unindexedCustomerId();
        $second = $this->unindexedCustomerId();
        $this->processor->set($first, $this->channel, 'first@example.com', 'First');
        $this->processor->set($second, $this->channel, 'second@example.com', 'Second');
        $this->activeCampaign->override('POST', 'contact/sync', new MockResponse('{"message":"Too many requests"}', [
            'http_code' => 429,
            'response_headers' => ['content-type' => 'application/json', 'retry-after' => '30'],
        ]));

        $this->dispatcher()->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, $this->connectionId, [$first, $second]);
        $this->runQueue(1);

        $queued = $this->queued();
        static::assertCount(1, $queued);
        $message = $queued[0]->getMessage();
        static::assertInstanceOf(SyncContactMessage::class, $message);
        static::assertSame([$first, $second], $message->entityIds);
        static::assertSame(1, $message->rateLimitDeferrals);
        static::assertGreaterThanOrEqual(30000, $queued[0]->last(DelayStamp::class)?->getDelay());
        static::assertCount(1, $this->contactSyncs(), 'the batch stops at the first 429');
        static::assertNull($this->store()->find($this->contactKey($first)), 'no failure recorded, attempts unchanged');
    }

    public function testOneFailingRecordDoesNotStopTheOthers(): void
    {
        $broken = $this->unindexedCustomerId();
        $fine = $this->unindexedCustomerId();
        $this->processor->set($broken, $this->channel, 'broken@example.com', 'Broken');
        $this->processor->set($fine, $this->channel, 'fine@example.com', 'Fine');
        $this->processor->errors[$broken] = new \RuntimeException('Bug in a writer');

        $this->dispatcher()->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, $this->connectionId, [$broken, $fine]);
        $this->runQueue();

        $brokenState = $this->store()->find($this->contactKey($broken));
        static::assertSame('internal_error', $brokenState?->lastErrorCode);
        static::assertNotNull($brokenState->nextAttemptAt);
        static::assertSame(SyncStatus::Synced, $this->store()->find($this->contactKey($fine))?->status);
    }

    public function testUnchangedPayloadIsNotSentAgain(): void
    {
        $customerId = $this->unindexedCustomerId();
        $this->processor->set($customerId, $this->channel, 'max@example.com', 'Max');

        $this->dispatcher()->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, $this->connectionId, [$customerId]);
        $this->dispatcher()->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, $this->connectionId, [$customerId]);
        static::assertSame(2, $this->runQueue());

        static::assertCount(1, $this->contactSyncs());
    }

    public function testRecordsAreSkippedWhenTheyMustNotReachTheConnection(): void
    {
        $otherChannel = $this->salesChannelIds(2)[1];
        $reassigned = $this->unindexedCustomerId();
        $skippedByBuilder = $this->unindexedCustomerId();
        $this->processor->set($reassigned, $otherChannel, 'other@example.com', 'Other');
        $this->processor->records[$skippedByBuilder] = new SkipReason('no_consent');

        $this->dispatcher()->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, $this->connectionId, [$reassigned, $skippedByBuilder]);
        $this->runQueue();

        static::assertSame([], $this->contactSyncs());
        static::assertSame(SkipReason::CHANNEL_REASSIGNED, $this->store()->find($this->contactKey($reassigned))?->lastErrorCode);
        static::assertSame('no_consent', $this->store()->find($this->contactKey($skippedByBuilder))?->lastErrorCode);

        $this->repo('activecampaign_connection')->update([['id' => $this->connectionId, 'active' => false]], Context::createDefaultContext());
        $this->dispatcher()->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, $this->connectionId, [$reassigned]);
        $this->runQueue();
        $state = $this->store()->find($this->contactKey($reassigned));
        static::assertSame(SyncStatus::Skipped, $state?->status);
        static::assertSame(SkipReason::CONNECTION_INACTIVE, $state->lastErrorCode);
    }

    public function testListenerCanChangeThePayload(): void
    {
        $customerId = $this->unindexedCustomerId();
        $this->processor->set($customerId, $this->channel, 'max@example.com', 'Max');
        $this->listener = static function (ActiveCampaignPayloadBuiltEvent $event): void {
            $event->setPayload($event->getPayload() + ['lastName' => 'Set by another plugin']);
        };
        $this->eventDispatcher()->addListener(ActiveCampaignPayloadBuiltEvent::class, $this->listener);

        $built = $this->payloadFactory()->build(SyncEntity::Customer, RemoteType::Contact, [$customerId], $this->connection(), Context::createDefaultContext())[$customerId] ?? null;
        static::assertInstanceOf(BuiltPayload::class, $built);
        static::assertSame('Set by another plugin', $built->payload['lastName'] ?? null);

        $this->dispatcher()->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, $this->connectionId, [$customerId]);
        $this->runQueue();

        static::assertStringContainsString('Set by another plugin', (string) ($this->contactSyncs()[0]['body'] ?? ''));
        static::assertSame($built->hash, $this->store()->find($this->contactKey($customerId))?->payloadHash, 'the change is part of the hash');
    }

    public function testBatchWriterSendsTheRecordsOfAMessageInOneCall(): void
    {
        $this->batchWriter = new FakeBatchContactWriter($this->processor);
        $ids = [$this->unindexedCustomerId(), $this->unindexedCustomerId(), $this->unindexedCustomerId()];
        foreach ($ids as $index => $id) {
            $this->processor->set($id, $this->channel, 'batch' . $index . '@example.com', 'Batch');
        }
        $this->store()->markSynced($this->contactKey($ids[2]), 'r-' . $ids[2], [], $this->payloadFactory()->build(SyncEntity::Customer, RemoteType::Contact, [$ids[2]], $this->connection(), Context::createDefaultContext())[$ids[2]]->hash ?? '', new \DateTimeImmutable());
        $busy = $this->service(RecordLock::class)->acquire($this->contactKey($ids[1]));
        static::assertNotNull($busy);

        $this->dispatcher()->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, $this->connectionId, $ids);
        $this->runQueue(1);
        $busy->release();

        static::assertSame([[$ids[0]]], $this->batchWriter->calls, 'unchanged and locked records are not passed');
        static::assertSame('r-' . $ids[0], $this->store()->find($this->contactKey($ids[0]))?->remoteId);
        $queued = $this->queued();
        static::assertCount(1, $queued, 'the locked record is deferred');
        $message = $queued[0]->getMessage();
        static::assertInstanceOf(SyncContactMessage::class, $message);
        static::assertSame([$ids[1]], $message->entityIds);
    }

    public function testBatchResultsAreRecordedPerRecordAndRateLimitedRecordsRequeued(): void
    {
        $this->batchWriter = new FakeBatchContactWriter($this->processor);
        [$fine, $invalid, $limited] = [$this->unindexedCustomerId(), $this->unindexedCustomerId(), $this->unindexedCustomerId()];
        foreach ([$fine, $invalid, $limited] as $id) {
            $this->processor->set($id, $this->channel, $id . '@example.com', 'Batch');
        }
        $this->processor->errors[$invalid] = new ValidationException('Invalid product', 422);
        $this->processor->errors[$limited] = new RateLimitedException('Throttled', 30);

        $this->dispatcher()->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, $this->connectionId, [$fine, $invalid, $limited]);
        $this->runQueue(1);

        static::assertSame(SyncStatus::Synced, $this->store()->find($this->contactKey($fine))?->status);
        $invalidState = $this->store()->find($this->contactKey($invalid));
        static::assertSame([SyncStatus::Failed, null], [$invalidState?->status, $invalidState?->nextAttemptAt], 'given up');
        static::assertNotSame(SyncStatus::Failed, $this->store()->find($this->contactKey($limited))?->status, 'no failure for a rate limit');
        $queued = $this->queued();
        static::assertCount(1, $queued);
        $message = $queued[0]->getMessage();
        static::assertInstanceOf(SyncContactMessage::class, $message);
        static::assertSame([[$limited], 1], [$message->entityIds, $message->rateLimitDeferrals]);
        static::assertGreaterThanOrEqual(30000, $queued[0]->last(DelayStamp::class)?->getDelay());
    }

    private function contactKey(string $customerId): SyncStateKey
    {
        return new SyncStateKey(SyncEntity::Customer, $customerId, $this->connectionId, RemoteType::Contact);
    }

    /**
     * What an indexer does: build, hash and record the change.
     */
    private function markPending(SyncStateKey $key): ChangeDecision
    {
        $built = $this->payloadFactory()->build($key->entity, $key->remoteType, [$key->entityId], $this->connection(), Context::createDefaultContext())[$key->entityId] ?? null;
        static::assertInstanceOf(BuiltPayload::class, $built);

        return $this->store()->markPending($key, $built->hash, new \DateTimeImmutable());
    }

    private function connection(): ConnectionEntity
    {
        $connection = $this->service(ConnectionResolver::class)->get($this->connectionId, Context::createDefaultContext());
        static::assertNotNull($connection);

        return $connection;
    }

    private function contactSyncAnswers(int $status): void
    {
        $body = $status === 200
            ? ['contact' => ['id' => '42', 'email' => 'max@example.com', 'firstName' => 'Max', 'lastName' => null, 'phone' => null]]
            : ['message' => 'Error', 'errors' => [['title' => 'Error ' . $status]]];
        $this->activeCampaign->override('POST', 'contact/sync', FakeActiveCampaign::json($body, $status));
    }

    /**
     * @return list<array{method: string, host: string, path: string, token: ?string, body: ?string}>
     */
    private function contactSyncs(): array
    {
        return array_values(array_filter($this->activeCampaign->requests, static fn (array $request): bool => $request['path'] === 'contact/sync'));
    }

    private function eventDispatcher(): EventDispatcherInterface
    {
        $dispatcher = static::getContainer()->get('event_dispatcher');
        static::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }
}
