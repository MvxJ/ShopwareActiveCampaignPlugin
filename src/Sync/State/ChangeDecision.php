<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State;

/**
 * Result of SyncStateStore::markPending(): whether a sync message has to be dispatched.
 */
enum ChangeDecision: string
{
    /** The payload changed: dispatch a message. */
    case Enqueue = 'enqueue';
    /** The payload equals the last one sent successfully: nothing to do. */
    case Unchanged = 'unchanged';
    /** The same payload is already queued: do not dispatch again. */
    case AlreadyQueued = 'already_queued';
    /**
     * A different change is already queued and its message has not run yet: the pending hash is
     * updated, the queued message reads the latest data. Do not dispatch again.
     */
    case Coalesced = 'coalesced';

    public function shouldDispatch(): bool
    {
        return $this === self::Enqueue;
    }
}
