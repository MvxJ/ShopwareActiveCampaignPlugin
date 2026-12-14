<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Schema;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reads and writes activecampaign_custom_object_schema (plain SQL). Reads are memoized per
 * connection until a write or a container reset, because payload builders ask for every batch.
 */
final class SchemaStateStore implements ResetInterface
{
    public const TABLE = 'activecampaign_custom_object_schema';

    /** @var array<string, array<string, SchemaState>> */
    private array $cache = [];

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function find(string $connectionId, string $typeKey): ?SchemaState
    {
        return $this->all($connectionId)[$typeKey] ?? null;
    }

    /**
     * @return array<string, SchemaState> keyed by type key
     */
    public function all(string $connectionId): array
    {
        $connectionId = strtolower($connectionId);
        if (isset($this->cache[$connectionId])) {
            return $this->cache[$connectionId];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `type_key`, `schema_id`, `slug`, `version`, `status`, `last_error`, `synced_at` FROM `' . self::TABLE . '` WHERE `connection_id` = ?',
            [Uuid::fromHexToBytes($connectionId)],
        );
        $states = [];
        foreach ($rows as $row) {
            $typeKey = \is_string($row['type_key']) ? $row['type_key'] : '';
            $states[$typeKey] = new SchemaState(
                $connectionId,
                $typeKey,
                \is_string($row['schema_id']) ? $row['schema_id'] : null,
                \is_string($row['slug']) ? $row['slug'] : '',
                is_numeric($row['version']) ? (int) $row['version'] : 0,
                SchemaStatus::tryFrom(\is_string($row['status']) ? $row['status'] : '') ?? SchemaStatus::Error,
                \is_string($row['last_error']) ? $row['last_error'] : null,
                \is_string($row['synced_at']) ? new \DateTimeImmutable($row['synced_at'], new \DateTimeZone('UTC')) : null,
            );
        }

        return $this->cache[$connectionId] = $states;
    }

    public function save(SchemaState $state): void
    {
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
        $this->connection->executeStatement(
            'INSERT INTO `' . self::TABLE . '` (`connection_id`, `type_key`, `schema_id`, `slug`, `version`, `status`, `last_error`, `synced_at`, `updated_at`)
             VALUES (:connection, :type, :schema, :slug, :version, :status, :error, :synced, :now)
             ON DUPLICATE KEY UPDATE `schema_id` = VALUES(`schema_id`), `slug` = VALUES(`slug`), `version` = VALUES(`version`),
                `status` = VALUES(`status`), `last_error` = VALUES(`last_error`), `synced_at` = VALUES(`synced_at`), `updated_at` = VALUES(`updated_at`)',
            [
                'connection' => Uuid::fromHexToBytes($state->connectionId),
                'type' => $state->typeKey,
                'schema' => $state->schemaId,
                'slug' => $state->slug,
                'version' => $state->version,
                'status' => $state->status->value,
                'error' => $state->lastError === null ? null : mb_substr($state->lastError, 0, 1024),
                'synced' => $state->syncedAt?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v'),
                'now' => $now,
            ],
        );
        unset($this->cache[strtolower($state->connectionId)]);
    }

    /**
     * Sets the status of every schema row of the connection (e.g. unavailable after a plan answer).
     */
    public function markAll(string $connectionId, SchemaStatus $status, ?string $error = null): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = ?, `last_error` = ?, `updated_at` = ? WHERE `connection_id` = ?',
            [$status->value, $error === null ? null : mb_substr($error, 0, 1024), (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v'), Uuid::fromHexToBytes($connectionId)],
        );
        unset($this->cache[strtolower($connectionId)]);
    }

    public function reset(): void
    {
        $this->cache = [];
    }
}
