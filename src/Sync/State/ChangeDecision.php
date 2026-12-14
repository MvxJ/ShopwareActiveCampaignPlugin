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

    public function shouldDispatch(): bool
    {
        return $this === self::Enqueue;
    }
}
