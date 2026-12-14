<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Payload;

/**
 * Payload of one record as built by a PayloadBuilderInterface, before the event and the hash. The
 * sales channel decides about the module gate; null for records without a channel (e.g. products).
 */
final readonly class PayloadDraft
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public ?string $salesChannelId,
        public array $payload,
    ) {
    }
}
