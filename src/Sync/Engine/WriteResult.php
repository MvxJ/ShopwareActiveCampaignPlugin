<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

/**
 * Result of a successful write: the remote id and a JSON merge patch for the remote references.
 */
final readonly class WriteResult
{
    /**
     * @param array<string, mixed> $remoteRefsPatch
     */
    public function __construct(
        public ?string $remoteId,
        public array $remoteRefsPatch = [],
    ) {
    }
}
