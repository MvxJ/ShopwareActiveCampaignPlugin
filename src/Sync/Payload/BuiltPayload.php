<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Payload;

/**
 * Final payload of one record (after ActiveCampaignPayloadBuiltEvent) and its PayloadHasher hash.
 */
final readonly class BuiltPayload
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public string $entityId,
        public ?string $salesChannelId,
        public array $payload,
        public string $hash,
    ) {
    }
}
