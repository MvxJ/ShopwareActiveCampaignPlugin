<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\BulkImport;

use Mvx\ActiveCampaign\Api\Http\JsonObject;

/**
 * Progress of a bulk import batch (GET /import/info). The response shape is not fully documented
 * (@todo sandbox): the typed properties are best effort, everything is kept in $raw.
 */
final readonly class BulkImportInfo
{
    /**
     * @param array<mixed> $raw
     */
    public function __construct(
        public string $batchId,
        public ?string $status,
        public array $raw = [],
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(string $batchId, array $data): self
    {
        return new self($batchId, (new JsonObject($data))->nullableString('status'), $data);
    }
}
