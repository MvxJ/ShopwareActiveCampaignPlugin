<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State;

use Shopware\Core\Framework\Uuid\Uuid;

/**
 * One row of activecampaign_sync_state as read by SyncStateStore. Ids are hex.
 */
final readonly class SyncStateRecord
{
    /**
     * @param array<string, mixed> $remoteRefs
     */
    public function __construct(
        public string $id,
        public SyncEntity $entity,
        public string $entityId,
        public string $connectionId,
        public RemoteType $remoteType,
        public ?string $remoteId,
        public array $remoteRefs,
        public ?string $payloadHash,
        public ?string $pendingHash,
        public SyncStatus $status,
        public int $attempts,
        public ?string $lastErrorCode,
        public ?string $lastError,
        public ?\DateTimeImmutable $nextAttemptAt,
        public ?\DateTimeImmutable $syncedAt,
        public ?\DateTimeImmutable $queuedAt = null,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $refs = \is_string($row['remote_refs'] ?? null) ? json_decode($row['remote_refs'], true) : null;

        return new self(
            Uuid::fromBytesToHex(self::string($row, 'id')),
            SyncEntity::from(self::string($row, 'entity_name')),
            Uuid::fromBytesToHex(self::string($row, 'entity_id')),
            Uuid::fromBytesToHex(self::string($row, 'connection_id')),
            RemoteType::from(self::string($row, 'remote_type')),
            self::nullableString($row, 'remote_id'),
            \is_array($refs) ? array_filter($refs, 'is_string', \ARRAY_FILTER_USE_KEY) : [],
            self::nullableString($row, 'payload_hash'),
            self::nullableString($row, 'pending_hash'),
            SyncStatus::from(self::string($row, 'status')),
            is_numeric($row['attempts'] ?? null) ? (int) $row['attempts'] : 0,
            self::nullableString($row, 'last_error_code'),
            self::nullableString($row, 'last_error'),
            self::date($row, 'next_attempt_at'),
            self::date($row, 'synced_at'),
            self::date($row, 'queued_at'),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function string(array $row, string $key): string
    {
        $value = $row[$key] ?? null;
        if (!\is_string($value)) {
            throw new \UnexpectedValueException(\sprintf('Column %s of a sync state row is not a string.', $key));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function nullableString(array $row, string $key): ?string
    {
        $value = $row[$key] ?? null;

        return \is_string($value) ? $value : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function date(array $row, string $key): ?\DateTimeImmutable
    {
        $value = self::nullableString($row, $key);

        // stored in UTC (SyncStateStore)
        return $value === null ? null : new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
    }
}
