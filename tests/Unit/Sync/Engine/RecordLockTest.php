<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Sync\Engine;

use Mvx\ActiveCampaign\Sync\Engine\RecordLock;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(RecordLock::class)]
final class RecordLockTest extends TestCase
{
    public function testSecondWorkerCannotLockTheSameRecord(): void
    {
        $store = new InMemoryStore();
        $workerA = new RecordLock(new LockFactory($store));
        $workerB = new RecordLock(new LockFactory($store));
        $key = new SyncStateKey(SyncEntity::Order, 'o1', 'c1', RemoteType::EcomOrder);

        $lock = $workerA->acquire($key);
        static::assertNotNull($lock);
        static::assertNull($workerB->acquire($key));
        static::assertNotNull($workerB->acquire(new SyncStateKey(SyncEntity::Order, 'o2', 'c1', RemoteType::EcomOrder)));

        $lock->release();
        static::assertNotNull($workerB->acquire($key));
    }
}
