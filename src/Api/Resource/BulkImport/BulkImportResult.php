<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\BulkImport;

/**
 * Aggregated answer of all chunks of one import() call.
 */
final readonly class BulkImportResult
{
    /**
     * @param list<string> $batchIds one per request
     * @param list<string> $messages
     */
    public function __construct(
        public bool $success,
        public int $queuedContacts,
        public array $batchIds,
        public array $messages = [],
    ) {
    }
}
