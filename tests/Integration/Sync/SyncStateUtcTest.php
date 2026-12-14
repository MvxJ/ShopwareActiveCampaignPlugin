<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Sync;

use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Integration\Traits\OrderFixture;

/**
 * Sync state dates are stored in UTC like DAL dates, also when PHP runs in another time zone (the
 * dockware shops use Europe/Berlin), and compared correctly.
 */
#[CoversClass(SyncStateStore::class)]
#[CoversClass(SyncStateRecord::class)]
final class SyncStateUtcTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    private string $timeZone;

    protected function setUp(): void
    {
        $this->timeZone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timeZone);
    }

    public function testDatesAreWrittenAndReadInUtc(): void
    {
        $key = $this->key(SyncEntity::Customer, $this->newCustomerId(), $this->newConnection());
        $now = new \DateTimeImmutable('2026-12-14 12:00:00');

        $this->store()->markPending($key, str_repeat('a', 64), $now);

        $row = $this->db()->fetchAssociative(
            'SELECT `queued_at`, `created_at` FROM `activecampaign_sync_state` WHERE `entity_id` = ?',
            [Uuid::fromHexToBytes($key->entityId)],
        );
        static::assertIsArray($row);
        static::assertIsString($row['queued_at']);
        static::assertIsString($row['created_at']);
        static::assertStringStartsWith('2026-12-14 11:00:00', $row['queued_at']);
        static::assertStringStartsWith('2026-12-14 11:00:00', $row['created_at']);

        $record = $this->store()->find($key);
        static::assertNotNull($record);
        static::assertNotNull($record->queuedAt);
        static::assertSame($now->getTimestamp(), $record->queuedAt->getTimestamp());
    }

    public function testComparisonsUseTheSameTimeZone(): void
    {
        $key = $this->key(SyncEntity::Customer, $this->newCustomerId(), $this->newConnection());
        $queuedAt = new \DateTimeImmutable('2026-12-14 12:00:00');
        $this->store()->markPending($key, str_repeat('a', 64), $queuedAt);

        $stale = fn (string $before): array => array_filter(
            $this->store()->findStalePending(new \DateTimeImmutable($before), 1000),
            static fn (SyncStateRecord $record): bool => $record->entityId === $key->entityId,
        );

        static::assertCount(0, $stale('2026-12-14 11:30:00 Europe/Berlin'));
        static::assertCount(1, $stale('2026-12-14 12:30:00 Europe/Berlin'));
        static::assertCount(1, $stale('2026-12-14 11:30:00 UTC'));
    }
}
