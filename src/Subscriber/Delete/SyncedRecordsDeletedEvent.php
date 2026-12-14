<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Subscriber\Delete;

use Shopware\Core\Framework\Context;

/**
 * Synced records were deleted in Shopware. Dispatched once per delete write, after the delete
 * succeeded and inside its database transaction; the sync state rows are already gone (foreign
 * key cascade), the remote ids are only available here.
 *
 * Contract for listeners: dispatch queue messages only (e.g. delete or anonymize the contact),
 * never call ActiveCampaign. Deletion is not an event switch: whether a delete is propagated is
 * decided by the listener (privacy settings).
 */
final readonly class SyncedRecordsDeletedEvent
{
    /**
     * @param non-empty-list<DeletedSyncRecord> $records
     */
    public function __construct(
        public array $records,
        public Context $context,
    ) {
    }
}
