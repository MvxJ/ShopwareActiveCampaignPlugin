<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Run;

use Shopware\Core\Framework\Uuid\Uuid;

/**
 * One row of activecampaign_migration_run. Ids are hex; dates UTC.
 */
final readonly class MigrationRun
{
    /** A dry run older than this cannot be applied any more. */
    public const REVIEW_VALID_HOURS = 24;

    /**
     * @param array<string, mixed> $cursor
     * @param array<string, mixed> $counts
     * @param array<string, mixed> $detected
     * @param array<string, mixed> $options
     */
    public function __construct(
        public string $id,
        public string $connectionId,
        public MigrationMode $mode,
        public MigrationStatus $status,
        public ?MigrationPhase $phase,
        public array $cursor,
        public array $counts,
        public array $detected,
        public array $options,
        public ?int $legacyConnectionId,
        public ?string $error,
        public ?\DateTimeImmutable $reviewedAt,
        public ?\DateTimeImmutable $appliedAt,
        public \DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            Uuid::fromBytesToHex(self::string($row['id'])),
            Uuid::fromBytesToHex(self::string($row['connection_id'])),
            MigrationMode::from(self::string($row['mode'])),
            MigrationStatus::from(self::string($row['status'])),
            \is_string($row['phase']) ? MigrationPhase::tryFrom($row['phase']) : null,
            self::json($row['cursor']),
            self::json($row['counts']),
            self::json($row['detected']),
            self::json($row['options']),
            is_numeric($row['legacy_deep_data_connection_id']) ? (int) $row['legacy_deep_data_connection_id'] : null,
            \is_string($row['error']) ? $row['error'] : null,
            self::date($row['reviewed_at']),
            self::date($row['applied_at']),
            self::date($row['created_at']) ?? new \DateTimeImmutable(),
            self::date($row['updated_at']),
        );
    }

    /**
     * Whether the dry run can be applied now: done and younger than REVIEW_VALID_HOURS.
     */
    public function canApply(\DateTimeImmutable $now): bool
    {
        return $this->status === MigrationStatus::Reviewed && $this->reviewedAt !== null
            && $this->reviewedAt > $now->modify('-' . self::REVIEW_VALID_HOURS . ' hours');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(\DateTimeImmutable $now = new \DateTimeImmutable()): array
    {
        return [
            'id' => $this->id,
            'connectionId' => $this->connectionId,
            'mode' => $this->mode->value,
            'status' => $this->status->value,
            'phase' => $this->phase?->value,
            'counts' => (object) $this->counts,
            'detected' => (object) $this->detected,
            'options' => (object) $this->options,
            'legacyConnectionId' => $this->legacyConnectionId,
            'error' => $this->error,
            'canApply' => $this->canApply($now),
            'reviewedAt' => $this->reviewedAt?->format(\DATE_ATOM),
            'appliedAt' => $this->appliedAt?->format(\DATE_ATOM),
            'createdAt' => $this->createdAt->format(\DATE_ATOM),
            'updatedAt' => $this->updatedAt?->format(\DATE_ATOM),
        ];
    }

    private static function string(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }

    /**
     * @return array<string, mixed>
     */
    private static function json(mixed $value): array
    {
        $decoded = \is_string($value) ? json_decode($value, true) : null;

        return \is_array($decoded) ? array_filter($decoded, 'is_string', \ARRAY_FILTER_USE_KEY) : [];
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        return \is_string($value) ? new \DateTimeImmutable($value, new \DateTimeZone('UTC')) : null;
    }
}
