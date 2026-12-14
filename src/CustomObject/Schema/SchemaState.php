<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Schema;

/**
 * Row of activecampaign_custom_object_schema: the ActiveCampaign schema of a type in a connection.
 */
final readonly class SchemaState
{
    public function __construct(
        public string $connectionId,
        public string $typeKey,
        public ?string $schemaId,
        public string $slug,
        public int $version,
        public SchemaStatus $status,
        public ?string $lastError = null,
        public ?\DateTimeImmutable $syncedAt = null,
    ) {
    }

    public function isReady(): bool
    {
        return $this->status === SchemaStatus::Ready && $this->schemaId !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'typeKey' => $this->typeKey,
            'schemaId' => $this->schemaId,
            'slug' => $this->slug,
            'version' => $this->version,
            'status' => $this->status->value,
            'lastError' => $this->lastError,
            'syncedAt' => $this->syncedAt?->format(\DATE_ATOM),
        ];
    }
}
