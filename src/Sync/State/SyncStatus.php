<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State;

enum SyncStatus: string
{
    /** A change is queued (or a full resync was requested). */
    case Pending = 'pending';
    /** The last computed payload was sent successfully. */
    case Synced = 'synced';
    /** The last attempt failed; retried while next_attempt_at is set. */
    case Failed = 'failed';
    /** Deliberately not sent (e.g. no consent, module switched off). */
    case Skipped = 'skipped';
}
