<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Sync;

use Mvx\ActiveCampaign\Sync\State\ChangeDecision;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Integration\Traits\OrderFixture;

#[CoversClass(SyncStateStore::class)]
#[CoversClass(SyncStateRecord::class)]
final class SyncStateStoreTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    private const HASH_A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const HASH_B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    public function testMarkPendingDecisionTable(): void
    {
        $key = $this->key(SyncEntity::Customer, $this->newCustomerId(), $this->newConnection());
        $now = new \DateTimeImmutable();
        $store = $this->store();

        static::assertSame(ChangeDecision::Enqueue, $store->markPending($key, self::HASH_A, $now), 'new record');
        static::assertSame(ChangeDecision::AlreadyQueued, $store->markPending($key, self::HASH_A, $now), 'same change queued twice');
        static::assertSame(ChangeDecision::Enqueue, $store->markPending($key, self::HASH_B, $now), 'newer change while queued');

        $store->markSynced($key, '17', ['ecomCustomer' => '3'], self::HASH_B, $now);
        $record = $store->find($key);
        static::assertNotNull($record);
        static::assertSame(SyncStatus::Synced, $record->status);
        static::assertSame(self::HASH_B, $record->payloadHash);
        static::assertNull($record->pendingHash);
        static::assertSame('17', $record->remoteId);
        static::assertSame(['ecomCustomer' => '3'], $record->remoteRefs);

        static::assertSame(ChangeDecision::Unchanged, $store->markPending($key, self::HASH_B, $now), 'payload equals the last sent one');
        static::assertSame(ChangeDecision::Enqueue, $store->markPending($key, self::HASH_A, $now), 'payload changed after sync');
    }

    public function testMarkSyncedKeepsTheRowPendingWhenANewerChangeIsQueued(): void
    {
        $key = $this->key(SyncEntity::Customer, $this->newCustomerId(), $this->newConnection());
        $now = new \DateTimeImmutable();
        $store = $this->store();

        $store->markPending($key, self::HASH_A, $now);
        $store->markPending($key, self::HASH_B, $now);
        // The handler of the first message sent the older payload.
        $store->markSynced($key, '17', [], self::HASH_A, $now);

        $record = $store->find($key);
        static::assertNotNull($record);
        static::assertSame(SyncStatus::Pending, $record->status);
        static::assertSame(self::HASH_A, $record->payloadHash);
        static::assertSame(self::HASH_B, $record->pendingHash);
        static::assertSame(ChangeDecision::AlreadyQueued, $store->markPending($key, self::HASH_B, $now));
    }

    public function testRemoteRefsAreMergedAndRemoteIdIsKept(): void
    {
        $key = $this->key(SyncEntity::Customer, $this->newCustomerId(), $this->newConnection());
        $now = new \DateTimeImmutable();
        $store = $this->store();

        $store->markSynced($key, '17', ['lists' => ['3' => 1], 'account' => '7'], self::HASH_A, $now);
        $store->markSynced($key, null, ['lists' => ['4' => 1], 'account' => null], self::HASH_B, $now);

        $record = $store->find($key);
        static::assertNotNull($record);
        static::assertSame('17', $record->remoteId);
        static::assertSame(['lists' => ['3' => 1, '4' => 1]], $record->remoteRefs);
    }

    public function testFailuresAreCountedRedactedAndRetried(): void
    {
        $key = $this->key(SyncEntity::Customer, $this->newCustomerId(), $this->newConnection());
        $now = new \DateTimeImmutable('2026-12-01 10:00:00');
        $store = $this->store();

        $store->markPending($key, self::HASH_A, $now);
        $store->markFailed($key, 'rate_limited', 'Too many requests', $now->modify('+5 minutes'), $now);
        $store->markFailed($key, 'rate_limited', 'again', $now->modify('+10 minutes'), $now);

        $record = $store->find($key);
        static::assertNotNull($record);
        static::assertSame(SyncStatus::Failed, $record->status);
        static::assertSame(2, $record->attempts);
        static::assertSame('again', $record->lastError);

        $store->markFailed($key, 'validation', 'Contact john.doe@example.com rejected: ' . str_repeat('x', 2000), $now->modify('+10 minutes'), $now);
        $record = $store->find($key);
        static::assertNotNull($record);
        static::assertLessThanOrEqual(SyncStateStore::ERROR_MAX_LENGTH, mb_strlen((string) $record->lastError));
        static::assertStringNotContainsString('john.doe@example.com', (string) $record->lastError);

        static::assertSame([], $store->findDueForRetry($now->modify('+9 minutes'), 10));
        $due = $store->findDueForRetry($now->modify('+11 minutes'), 10);
        static::assertSame([$key->entityId], array_map(static fn (SyncStateRecord $record): string => $record->entityId, $due));

        $store->markSynced($key, '17', [], self::HASH_A, $now);
        $record = $store->find($key);
        static::assertNotNull($record);
        static::assertSame(0, $record->attempts);
        static::assertNull($record->lastError);
        static::assertNull($record->nextAttemptAt);
    }

    public function testRemoteLookupCountsResetAndPrune(): void
    {
        $connectionId = $this->newConnection();
        $otherConnectionId = $this->newConnection();
        $customerId = $this->newCustomerId();
        $recipientId = $this->newNewsletterRecipientId();
        $now = new \DateTimeImmutable();
        $store = $this->store();

        $contact = $this->key(SyncEntity::Customer, $customerId, $connectionId);
        $store->markSynced($contact, '17', [], self::HASH_A, $now);
        $store->markSynced($this->key(SyncEntity::Customer, $customerId, $connectionId, RemoteType::EcomCustomer), '99', [], self::HASH_A, $now);
        $store->markSynced($this->key(SyncEntity::NewsletterRecipient, $recipientId, $connectionId), '17', [], self::HASH_A, $now);
        $store->markSkipped($this->key(SyncEntity::Customer, $customerId, $otherConnectionId), 'no_consent', $now->modify('-40 days'));

        $byRemote = $store->findByRemoteId($connectionId, RemoteType::Contact, '17');
        static::assertCount(2, $byRemote);
        static::assertCount(3, $store->findForEntities(SyncEntity::Customer, [$customerId]));

        static::assertSame(['pending' => 0, 'synced' => 3, 'failed' => 0, 'skipped' => 0], $store->countByStatus($connectionId));
        static::assertSame(1, $store->countByStatus($otherConnectionId)['skipped']);

        static::assertSame(2, $store->resetForConnection($connectionId, SyncEntity::Customer));
        $record = $store->find($contact);
        static::assertNotNull($record);
        static::assertSame(SyncStatus::Pending, $record->status);
        static::assertNull($record->payloadHash);
        static::assertSame('17', $record->remoteId, 'remote ids survive a reset');
        static::assertSame(ChangeDecision::Enqueue, $store->markPending($contact, self::HASH_A, $now));

        static::assertSame(1, $store->pruneSkipped($now->modify('-30 days')));
        static::assertSame(0, $store->countByStatus($otherConnectionId)['skipped']);
    }

    public function testOrdersAndProductsUseTheLiveVersion(): void
    {
        $connectionId = $this->newConnection();
        $orderId = $this->newOrderId();
        $productId = $this->newProductId();
        $now = new \DateTimeImmutable();

        $this->store()->markPending($this->key(SyncEntity::Order, $orderId, $connectionId, RemoteType::EcomOrder), self::HASH_A, $now);
        $this->store()->markPending($this->key(SyncEntity::Product, $productId, $connectionId, RemoteType::Product), self::HASH_A, $now);

        static::assertSame(1, $this->countRows(
            'SELECT COUNT(*) FROM `activecampaign_sync_state` WHERE `order_id` = ? AND `entity_id` = `order_id` AND `order_version_id` = UNHEX(?)',
            [Uuid::fromHexToBytes($orderId), Defaults::LIVE_VERSION],
        ));
        static::assertSame(1, $this->countRows(
            'SELECT COUNT(*) FROM `activecampaign_sync_state` WHERE `product_id` = ? AND `entity_id` = `product_id` AND `product_version_id` = UNHEX(?)',
            [Uuid::fromHexToBytes($productId), Defaults::LIVE_VERSION],
        ));
    }

    public function testBatchOfAThousandRecordsNeedsFewQueries(): void
    {
        $connectionId = $this->newConnection();
        $ids = [];
        for ($i = 0; $i < 1000; ++$i) {
            $ids[] = Uuid::randomHex();
        }
        $this->insertCustomersFast($ids);
        $hashes = array_fill_keys($ids, self::HASH_A);
        $now = new \DateTimeImmutable();

        $queries = $this->countQueries(fn () => $this->store()->markPendingMany(SyncEntity::Customer, RemoteType::Contact, $connectionId, $hashes, $now));
        // Two chunks of 500 with one SELECT and one INSERT each; a server-side prepared statement may
        // count twice (prepare and execute), depending on the driver settings.
        static::assertLessThanOrEqual(8, $queries);

        $decisions = $this->store()->markPendingMany(SyncEntity::Customer, RemoteType::Contact, $connectionId, $hashes, $now);
        static::assertCount(1000, $decisions);
        static::assertSame(['already_queued'], array_values(array_unique(array_map(static fn (ChangeDecision $decision): string => $decision->value, $decisions))));
        static::assertSame(1000, $this->countRows(
            'SELECT COUNT(*) FROM `activecampaign_sync_state` WHERE `connection_id` = ?',
            [Uuid::fromHexToBytes($connectionId)],
        ));
    }

    /**
     * @param list<string> $ids
     */
    private function insertCustomersFast(array $ids): void
    {
        $template = $this->db()->fetchAssociative('SELECT * FROM `customer` WHERE `id` = ?', [Uuid::fromHexToBytes($this->newCustomerId())]);
        static::assertIsArray($template);
        foreach ($ids as $id) {
            $row = $template;
            $row['id'] = Uuid::fromHexToBytes($id);
            $row['email'] = 'bulk-' . $id . '@example.com';
            $row['customer_number'] = 'B-' . $id;
            unset($row['auto_increment']);
            $this->db()->insert('customer', $row);
        }
    }

    /**
     * Statements sent by the callback in this database session (MySQL status "Questions").
     */
    private function countQueries(callable $callback): int
    {
        $before = $this->questions();
        $callback();

        // The second SHOW STATUS statement counts itself.
        return $this->questions() - $before - 1;
    }

    private function questions(): int
    {
        $row = $this->db()->fetchAssociative("SHOW SESSION STATUS LIKE 'Questions'");
        static::assertIsArray($row);
        $value = $row['Value'] ?? null;
        static::assertTrue(is_numeric($value));

        return (int) $value;
    }
}
