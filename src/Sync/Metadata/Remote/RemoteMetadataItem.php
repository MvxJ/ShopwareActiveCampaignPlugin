<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Metadata\Remote;

/**
 * One cached ActiveCampaign object (id, name and, for automations, the status "1" active / "2"
 * inactive as ActiveCampaign sends it).
 */
final readonly class RemoteMetadataItem
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $status = null,
    ) {
    }

    /**
     * @return array{id: string, name: string, status: ?string}
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'status' => $this->status];
    }
}
