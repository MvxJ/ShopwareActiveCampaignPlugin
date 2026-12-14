<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Reads and writes sync state rows with plain SQL (hot path of indexers and queue handlers).
 * All ids are hex. It is the only writer that sets both the generic entity_id and the typed
 * foreign key column; orders and products always reference the live version.
 *
 * Change detection: payload_hash is the hash of the last payload sent successfully, pending_hash
 * the hash of the latest queued change. See markPending().
 */
final readonly class SyncStateStore
{
    public const TABLE = 'activecampaign_sync_state';
    public const ERROR_MAX_LENGTH = 1024;

    private const CHUNK_SIZE = 500;

    public function __construct(
        private Connection $connection,
        private Redactor $redactor,
    ) {
    }

    public function find(SyncStateKey $key): ?SyncStateRecord
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM `' . self::TABLE . '`
             WHERE `entity_name` = :entity AND `entity_id` = :entityId AND `connection_id` = :connectionId
               AND `remote_type` = :remoteType',
            [
                'entity' => $key->entity->value,
                'entityId' => Uuid::fromHexToBytes($key->entityId),
                'connectionId' => Uuid::fromHexToBytes($key->connectionId),
                'remoteType' => $key->remoteType->value,
            ],
        );

        return $row === false ? null : SyncStateRecord::fromRow($row);
    }

    /**
     * @param list<string> $entityIds
     *
     * @return array<string, SyncStateRecord> keyed by entity id
     */
    public function findMany(SyncEntity $entity, array $entityIds, string $connectionId, RemoteType $remoteType): array
    {
        $records = [];
        foreach (array_chunk(array_values(array_unique($entityIds)), self::CHUNK_SIZE) as $chunk) {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT * FROM `' . self::TABLE . '`
                 WHERE `entity_name` = :entity AND `entity_id` IN (:entityIds) AND `connection_id` = :connectionId
                   AND `remote_type` = :remoteType',
                [
                    'entity' => $entity->value,
                    'entityIds' => Uuid::fromHexToBytesList($chunk),
                    'connectionId' => Uuid::fromHexToBytes($connectionId),
                    'remoteType' => $remoteType->value,
                ],
                ['entityIds' => ArrayParameterType::BINARY],
            );
            foreach ($rows as $row) {
                $record = SyncStateRecord::fromRow($row);
                $records[$record->entityId] = $record;
            }
        }

        return $records;
    }

    /**
     * All rows of the given records, across connections and remote types. Delete subscribers must
     * call this before the delete (EntityDeleteEvent): the foreign keys remove the rows together
     * with the record.
     *
     * @param list<string> $entityIds
     *
     * @return list<SyncStateRecord>
     */
    public function findForEntities(SyncEntity $entity, array $entityIds): array
    {
        $records = [];
        foreach (array_chunk(array_values(array_unique($entityIds)), self::CHUNK_SIZE) as $chunk) {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT * FROM `' . self::TABLE . '` WHERE `entity_name` = :entity AND `entity_id` IN (:entityIds)',
                ['entity' => $entity->value, 'entityIds' => Uuid::fromHexToBytesList($chunk)],
                ['entityIds' => ArrayParameterType::BINARY],
            );
            foreach ($rows as $row) {
                $records[] = SyncStateRecord::fromRow($row);
            }
        }

        return $records;
    }

    /**
     * @return list<SyncStateRecord>
     */
    public function findByRemoteId(string $connectionId, RemoteType $remoteType, string $remoteId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM `' . self::TABLE . '`
             WHERE `connection_id` = :connectionId AND `remote_type` = :remoteType AND `remote_id` = :remoteId',
            ['connectionId' => Uuid::fromHexToBytes($connectionId), 'remoteType' => $remoteType->value, 'remoteId' => $remoteId],
        );

        return array_map(SyncStateRecord::fromRow(...), $rows);
    }

    /**
     * Records a computed payload hash and decides whether a sync message has to be dispatched:
     * - the hash equals the last payload sent and the row is synced: Unchanged
     * - the same hash is already queued (row pending): AlreadyQueued
     * - otherwise the hash becomes the pending hash and the row pending: Enqueue
     */
    public function markPending(SyncStateKey $key, string $hash, \DateTimeImmutable $now): ChangeDecision
    {
        $decisions = $this->markPendingMany($key->entity, $key->remoteType, $key->connectionId, [$key->entityId => $hash], $now);

        return $decisions[$key->entityId];
    }

    /**
     * Batch variant of markPending() for indexers: two queries per 500 records.
     *
     * @param array<string, string> $hashes payload hash keyed by entity id (hex)
     *
     * @return array<string, ChangeDecision> keyed by entity id
     */
    public function markPendingMany(SyncEntity $entity, RemoteType $remoteType, string $connectionId, array $hashes, \DateTimeImmutable $now): array
    {
        $decisions = [];
        foreach (array_chunk($hashes, self::CHUNK_SIZE, true) as $chunk) {
            $existing = $this->findMany($entity, array_map('strval', array_keys($chunk)), $connectionId, $remoteType);
            $enqueue = [];
            foreach ($chunk as $entityId => $hash) {
                $entityId = (string) $entityId;
                $decision = self::decide($existing[$entityId] ?? null, $hash);
                $decisions[$entityId] = $decision;
                if ($decision === ChangeDecision::Enqueue) {
                    $enqueue[$entityId] = $hash;
                }
            }

            if ($enqueue !== []) {
                $this->upsertPending($entity, $remoteType, $connectionId, $enqueue, $now);
            }
        }

        return $decisions;
    }

    /**
     * Records a successful send. Clears attempts, errors and the retry time, merges the remote
     * references (JSON merge patch: a null value removes a key) and keeps the row pending when a
     * newer change was queued in the meantime.
     *
     * @param array<string, mixed> $remoteRefsPatch
     */
    public function markSynced(SyncStateKey $key, ?string $remoteId, array $remoteRefsPatch, string $sentHash, \DateTimeImmutable $now): void
    {
        $values = $this->insertValues($key, $now) + [
            'remote_id' => $remoteId,
            'remote_refs' => json_encode((object) $remoteRefsPatch, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION),
            'payload_hash' => $sentHash,
            'status' => SyncStatus::Synced->value,
            'synced_at' => self::date($now),
        ];

        // MySQL applies the assignments from left to right, so status is computed before pending_hash changes.
        $this->upsert($values, <<<'SQL'
            `status` = IF(`pending_hash` IS NULL OR `pending_hash` = VALUES(`payload_hash`), 'synced', 'pending'),
            `pending_hash` = IF(`pending_hash` = VALUES(`payload_hash`), NULL, `pending_hash`),
            `payload_hash` = VALUES(`payload_hash`),
            `remote_id` = COALESCE(VALUES(`remote_id`), `remote_id`),
            `remote_refs` = JSON_MERGE_PATCH(COALESCE(`remote_refs`, '{}'), VALUES(`remote_refs`)),
            `attempts` = 0,
            `last_error_code` = NULL,
            `last_error` = NULL,
            `next_attempt_at` = NULL,
            `synced_at` = VALUES(`synced_at`),
            `updated_at` = VALUES(`created_at`)
            SQL);
    }

    /**
     * Records a failed attempt (attempts + 1). A null $nextAttemptAt means the sync gave up; the
     * queue layer decides about the number of attempts and the backoff. The message is redacted and
     * truncated.
     */
    public function markFailed(SyncStateKey $key, string $errorCode, string $message, ?\DateTimeImmutable $nextAttemptAt, \DateTimeImmutable $now): void
    {
        $values = $this->insertValues($key, $now) + [
            'status' => SyncStatus::Failed->value,
            'attempts' => 1,
            'last_error_code' => mb_substr($errorCode, 0, 64),
            'last_error' => mb_substr($this->redactor->redactString($message), 0, self::ERROR_MAX_LENGTH),
            'next_attempt_at' => $nextAttemptAt === null ? null : self::date($nextAttemptAt),
        ];

        $this->upsert($values, <<<'SQL'
            `status` = VALUES(`status`),
            `attempts` = LEAST(`attempts` + 1, 65535),
            `last_error_code` = VALUES(`last_error_code`),
            `last_error` = VALUES(`last_error`),
            `next_attempt_at` = VALUES(`next_attempt_at`),
            `updated_at` = VALUES(`created_at`)
            SQL);
    }

    /**
     * Records that the record is deliberately not sent (no consent, module off, ...).
     */
    public function markSkipped(SyncStateKey $key, string $reasonCode, \DateTimeImmutable $now): void
    {
        $values = $this->insertValues($key, $now) + [
            'status' => SyncStatus::Skipped->value,
            'last_error_code' => mb_substr($reasonCode, 0, 64),
        ];

        $this->upsert($values, <<<'SQL'
            `status` = VALUES(`status`),
            `pending_hash` = NULL,
            `last_error_code` = VALUES(`last_error_code`),
            `last_error` = NULL,
            `next_attempt_at` = NULL,
            `updated_at` = VALUES(`created_at`)
            SQL);
    }

    /**
     * @return list<SyncStateRecord> failed rows whose retry time has come, oldest first
     */
    public function findDueForRetry(\DateTimeImmutable $now, int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM `' . self::TABLE . '`
             WHERE `status` = :status AND `next_attempt_at` IS NOT NULL AND `next_attempt_at` <= :now
             ORDER BY `next_attempt_at` LIMIT ' . max(1, $limit),
            ['status' => SyncStatus::Failed->value, 'now' => self::date($now)],
        );

        return array_map(SyncStateRecord::fromRow(...), $rows);
    }

    /**
     * Forgets the sent payloads of a connection (optionally of one entity) so that the next index
     * run sends everything again, e.g. after the field mapping changed.
     *
     * @return int number of rows reset
     */
    public function resetForConnection(string $connectionId, ?SyncEntity $entity = null): int
    {
        $sql = 'UPDATE `' . self::TABLE . '`
                SET `payload_hash` = NULL, `pending_hash` = NULL, `status` = :status, `attempts` = 0,
                    `last_error_code` = NULL, `last_error` = NULL, `next_attempt_at` = NULL, `updated_at` = :now
                WHERE `connection_id` = :connectionId';
        $parameters = [
            'status' => SyncStatus::Pending->value,
            'now' => self::date(new \DateTimeImmutable()),
            'connectionId' => Uuid::fromHexToBytes($connectionId),
        ];

        if ($entity !== null) {
            $sql .= ' AND `entity_name` = :entity';
            $parameters['entity'] = $entity->value;
        }

        return (int) $this->connection->executeStatement($sql, $parameters);
    }

    /**
     * @return array<string, int> number of rows per status (every status present)
     */
    public function countByStatus(string $connectionId): array
    {
        $counts = array_fill_keys(array_map(static fn (SyncStatus $status): string => $status->value, SyncStatus::cases()), 0);

        $rows = $this->connection->fetchAllKeyValue(
            'SELECT `status`, COUNT(*) FROM `' . self::TABLE . '` WHERE `connection_id` = :connectionId GROUP BY `status`',
            ['connectionId' => Uuid::fromHexToBytes($connectionId)],
        );
        foreach ($rows as $status => $count) {
            $counts[(string) $status] = is_numeric($count) ? (int) $count : 0;
        }

        return $counts;
    }

    /**
     * Deletes skipped rows not touched since $before.
     *
     * @return int number of rows deleted
     */
    public function pruneSkipped(\DateTimeImmutable $before): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM `' . self::TABLE . '` WHERE `status` = :status AND COALESCE(`updated_at`, `created_at`) < :before',
            ['status' => SyncStatus::Skipped->value, 'before' => self::date($before)],
        );
    }

    private static function decide(?SyncStateRecord $record, string $hash): ChangeDecision
    {
        if ($record === null) {
            return ChangeDecision::Enqueue;
        }

        if ($record->status === SyncStatus::Synced && $record->payloadHash === $hash) {
            return ChangeDecision::Unchanged;
        }

        if ($record->status === SyncStatus::Pending && $record->pendingHash === $hash) {
            return ChangeDecision::AlreadyQueued;
        }

        return ChangeDecision::Enqueue;
    }

    /**
     * @param array<string, string> $hashes
     */
    private function upsertPending(SyncEntity $entity, RemoteType $remoteType, string $connectionId, array $hashes, \DateTimeImmutable $now): void
    {
        $columns = null;
        $placeholders = [];
        $parameters = [];
        foreach ($hashes as $entityId => $hash) {
            $row = $this->insertValues(new SyncStateKey($entity, (string) $entityId, $connectionId, $remoteType), $now) + [
                'pending_hash' => $hash,
                'status' => SyncStatus::Pending->value,
                'queued_at' => self::date($now),
            ];
            $columns ??= array_keys($row);
            $placeholders[] = '(' . implode(', ', array_fill(0, \count($row), '?')) . ')';
            array_push($parameters, ...array_values($row));
        }

        if ($columns === null) {
            return;
        }

        $this->connection->executeStatement(
            \sprintf(
                'INSERT INTO `%s` (%s) VALUES %s ON DUPLICATE KEY UPDATE %s',
                self::TABLE,
                implode(', ', array_map(static fn (string $column): string => '`' . $column . '`', $columns)),
                implode(', ', $placeholders),
                '`pending_hash` = VALUES(`pending_hash`), `status` = VALUES(`status`), `queued_at` = VALUES(`queued_at`),
                 `next_attempt_at` = NULL, `updated_at` = VALUES(`created_at`)',
            ),
            $parameters,
        );
    }

    /**
     * @param array<string, mixed> $values
     */
    private function upsert(array $values, string $onDuplicate): void
    {
        $this->connection->executeStatement(
            \sprintf(
                'INSERT INTO `%s` (%s) VALUES (%s) ON DUPLICATE KEY UPDATE %s',
                self::TABLE,
                implode(', ', array_map(static fn (string $column): string => '`' . $column . '`', array_keys($values))),
                implode(', ', array_fill(0, \count($values), '?')),
                $onDuplicate,
            ),
            array_values($values),
        );
    }

    /**
     * Columns of a new row: identity, the typed foreign key (live version) and created_at.
     *
     * @return array<string, mixed>
     */
    private function insertValues(SyncStateKey $key, \DateTimeImmutable $now): array
    {
        $entityId = Uuid::fromHexToBytes($key->entityId);
        $values = [
            'id' => Uuid::randomBytes(),
            'connection_id' => Uuid::fromHexToBytes($key->connectionId),
            'entity_name' => $key->entity->value,
            'entity_id' => $entityId,
            'remote_type' => $key->remoteType->value,
            $key->entity->fkColumn() => $entityId,
        ];

        $versionColumn = $key->entity->versionColumn();
        if ($versionColumn !== null) {
            $values[$versionColumn] = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        }

        return $values + ['created_at' => self::date($now)];
    }

    private static function date(\DateTimeImmutable $date): string
    {
        return $date->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
