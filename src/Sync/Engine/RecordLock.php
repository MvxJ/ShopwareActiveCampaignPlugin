<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;

/**
 * Per-record lock across workers (LOCK_DSN), so that two workers never create the same remote
 * object twice. Non-blocking: a busy record is deferred.
 */
final readonly class RecordLock
{
    public const TTL_SECONDS = 60.0;

    public function __construct(
        private LockFactory $lockFactory,
    ) {
    }

    public function acquire(SyncStateKey $key): ?LockInterface
    {
        $lock = $this->lockFactory->createLock(self::name($key), self::TTL_SECONDS);

        return $lock->acquire() ? $lock : null;
    }

    /**
     * Waits for the lock: for writes of a dependent record (the e-commerce customer of an order or
     * cart), which must not be skipped.
     */
    public function acquireBlocking(SyncStateKey $key): LockInterface
    {
        $lock = $this->lockFactory->createLock(self::name($key), self::TTL_SECONDS);
        $lock->acquire(true);

        return $lock;
    }

    public static function name(SyncStateKey $key): string
    {
        return 'mvx_ac_sync.' . sha1(implode('|', [$key->connectionId, $key->entity->value, $key->entityId, $key->remoteType->value]));
    }
}
