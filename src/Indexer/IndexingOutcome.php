<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Indexer;

/**
 * Counts of one RecordChangeProcessor run (per record and remote type), for logs and callers.
 */
final class IndexingOutcome
{
    /** Changed payloads: a message was dispatched for them. */
    public int $enqueued = 0;

    /** Unchanged, already queued or coalesced into a queued change. */
    public int $unchanged = 0;

    /** Module off, no (usable) connection for the record's sales channel. */
    public int $gated = 0;

    /** The builder skipped the record (SkipReason). */
    public int $skipped = 0;

    /** Record no longer exists. */
    public int $gone = 0;

    /** Number of queue messages dispatched. */
    public int $messages = 0;

    public function add(self $other): void
    {
        $this->enqueued += $other->enqueued;
        $this->unchanged += $other->unchanged;
        $this->gated += $other->gated;
        $this->skipped += $other->skipped;
        $this->gone += $other->gone;
        $this->messages += $other->messages;
    }

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return [
            'enqueued' => $this->enqueued,
            'unchanged' => $this->unchanged,
            'gated' => $this->gated,
            'skipped' => $this->skipped,
            'gone' => $this->gone,
            'messages' => $this->messages,
        ];
    }
}
