<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads and writes sync state rows with plain SQL (hot path of indexers and queue handlers).
 * All ids are hex. It is the only writer that sets both the generic entity_id and the typed
 * foreign key column; orders and products always reference the live version.
 *
 * Dates are written and compared in UTC (see date()).
 *
 * Change detection: payload_hash is the hash of the last payload sent successfully, pending_hash
 * the hash of the latest queued change. See markPending().
 *
 * Coalescing: while a change is queued (queued_at younger than the coalesce window) further changes
 * only update pending_hash; the queued message builds the payload from the latest data.
 */
final readonly class SyncStateStore
{
    public const TABLE = 'activecampaign_sync_state';
    public const ERROR_MAX_LENGTH = 1024;

    private const CHUNK_SIZE = 500;

    public function __construct(
        private Connection $connection,
        private Redactor $redactor,
        #[Autowire(param: 'mvx_active_campaign.sync.coalesce_window_seconds')]
        private int $coalesceWindowSeconds = 900,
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
     * - another change is queued and younger than the coalesce window: Coalesced (pending hash updated)
     * - otherwise the hash becomes the pending hash and the row pending: Enqueue (attempts start at 0)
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
        $coalesceAfter = $now->modify('-' . $this->coalesceWindowSeconds . ' seconds');
        foreach (array_chunk($hashes, self::CHUNK_SIZE, true) as $chunk) {
            $existing = $this->findMany($entity, array_map('strval', array_keys($chunk)), $connectionId, $remoteType);
            $enqueue = [];
            $coalesce = [];
            foreach ($chunk as $entityId => $hash) {
                $entityId = (string) $entityId;
                $decision = self::decide($existing[$entityId] ?? null, $hash, $coalesceAfter);
                $decisions[$entityId] = $decision;
                if ($decision === ChangeDecision::Enqueue) {
                    $enqueue[$entityId] = $hash;
                } elseif ($decision === ChangeDecision::Coalesced) {
                    $coalesce[$entityId] = $hash;
                }
            }

            foreach ($this->writePending($entity, $remoteType, $connectionId, $enqueue, $now, true) as $deletedId) {
                unset($decisions[$deletedId]);
            }
            foreach ($this->writePending($entity, $remoteType, $connectionId, $coalesce, $now, false) as $deletedId) {
                unset($decisions[$deletedId]);
            }
        }

        return $decisions;
    }

    /**
     * Writes the pending rows of a chunk. When a record of the chunk was deleted meanwhile (foreign
     * key violation), the rows are written one by one and the ids of deleted records are returned.
     *
     * @param array<string, string> $hashes
     *
     * @return list<string> ids of records that no longer exist
     */
    private function writePending(SyncEntity $entity, RemoteType $remoteType, string $connectionId, array $hashes, \DateTimeImmutable $now, bool $enqueue): array
    {
        if ($hashes === []) {
            return [];
        }

        try {
            $this->upsertPending($entity, $remoteType, $connectionId, $hashes, $now, $enqueue);

            return [];
        } catch (ForeignKeyConstraintViolationException) {
            if (\count($hashes) === 1) {
                return [(string) array_key_first($hashes)];
            }
        }

        $deleted = [];
        foreach ($hashes as $entityId => $hash) {
            try {
                $this->upsertPending($entity, $remoteType, $connectionId, [(string) $entityId => $hash], $now, $enqueue);
            } catch (ForeignKeyConstraintViolationException) {
                $deleted[] = (string) $entityId;
            }
        }

        return $deleted;
    }

    /**
     * Records a successful send. Clears attempts, errors and the retry time, merges the remote
     * references (JSON merge patch: a null value removes a key) and keeps the row pending when a
     * newer change was queued in the meantime.
     *
     * @param array<string, mixed> $remoteRefsPatch
     *
     * @return bool true when a newer change is still pending (it needs another message)
     */
    public function markSynced(SyncStateKey $key, ?string $remoteId, array $remoteRefsPatch, string $sentHash, \DateTimeImmutable $now): bool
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

        return $this->find($key)?->status === SyncStatus::Pending;
    }

    /**
     * Saves remote references of a write that failed half way (JSON merge patch), so that a retry
     * knows what was already done in ActiveCampaign. Status and hashes are not touched.
     *
     * @param array<string, mixed> $remoteRefsPatch
     */
    public function patchRemoteRefs(SyncStateKey $key, array $remoteRefsPatch): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '`
             SET `remote_refs` = JSON_MERGE_PATCH(COALESCE(`remote_refs`, \'{}\'), :patch)
             WHERE `entity_name` = :entity AND `entity_id` = :entityId AND `connection_id` = :connectionId AND `remote_type` = :remoteType',
            [
                'patch' => json_encode((object) $remoteRefsPatch, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION),
                'entity' => $key->entity->value,
                'entityId' => Uuid::fromHexToBytes($key->entityId),
                'connectionId' => Uuid::fromHexToBytes($key->connectionId),
                'remoteType' => $key->remoteType->value,
            ],
        );
    }

    /**
     * Records a change that came from ActiveCampaign (webhook) as already sent: when the row is
     * synced with $oldHash, the new payload hash is stored and the remote references are patched
     * (JSON merge patch). A row that is not in sync is left alone.
     *
     * @param array<string, mixed> $remoteRefsPatch
     *
     * @return bool true when the change was adopted
     */
    public function adoptRemoteChange(SyncStateKey $key, string $oldHash, string $newHash, array $remoteRefsPatch, ?\DateTimeImmutable $now = null): bool
    {
        return $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '`
             SET `payload_hash` = :newHash, `remote_refs` = JSON_MERGE_PATCH(COALESCE(`remote_refs`, \'{}\'), :patch), `updated_at` = :now
             WHERE `entity_name` = :entity AND `entity_id` = :entityId AND `connection_id` = :connectionId AND `remote_type` = :remoteType
               AND `payload_hash` = :oldHash AND `status` = :synced',
            [
                'newHash' => $newHash,
                'patch' => json_encode((object) $remoteRefsPatch, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION),
                'now' => self::date($now ?? new \DateTimeImmutable()),
                'entity' => $key->entity->value,
                'entityId' => Uuid::fromHexToBytes($key->entityId),
                'connectionId' => Uuid::fromHexToBytes($key->connectionId),
                'remoteType' => $key->remoteType->value,
                'oldHash' => $oldHash,
                'synced' => SyncStatus::Synced->value,
            ],
        ) > 0 || ($oldHash === $newHash && $remoteRefsPatch === [] && $this->find($key)?->status === SyncStatus::Synced);
    }

    /**
     * The built payload equals the last one sent: nothing is sent, a queued change of the same data
     * is resolved (synced, no pending hash).
     */
    public function resolveUnchanged(SyncStateKey $key, string $hash, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '`
             SET `status` = :synced, `pending_hash` = NULL, `attempts` = 0, `last_error_code` = NULL, `last_error` = NULL,
                 `next_attempt_at` = NULL, `updated_at` = :now
             WHERE `entity_name` = :entity AND `entity_id` = :entityId AND `connection_id` = :connectionId
               AND `remote_type` = :remoteType AND `payload_hash` = :hash AND `status` <> :synced',
            [
                'synced' => SyncStatus::Synced->value,
                'now' => self::date($now),
                'entity' => $key->entity->value,
                'entityId' => Uuid::fromHexToBytes($key->entityId),
                'connectionId' => Uuid::fromHexToBytes($key->connectionId),
                'remoteType' => $key->remoteType->value,
                'hash' => $hash,
            ],
        );
    }

    /**
     * Puts rows back into the queue (retry task, lost messages, manual retry): pending, no retry
     * time, queued now. Attempts are kept unless $resetAttempts (manual retry of given-up rows).
     *
     * @param list<string> $ids sync state row ids (hex)
     */
    public function markRequeued(array $ids, \DateTimeImmutable $now, bool $resetAttempts = false): void
    {
        foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
            $this->connection->executeStatement(
                'UPDATE `' . self::TABLE . '`
                 SET `status` = :pending, `next_attempt_at` = NULL, `queued_at` = :now, `updated_at` = :now'
                    . ($resetAttempts ? ', `attempts` = 0' : '') . '
                 WHERE `id` IN (:ids)',
                ['pending' => SyncStatus::Pending->value, 'now' => self::date($now), 'ids' => Uuid::fromHexToBytesList($chunk)],
                ['ids' => ArrayParameterType::BINARY],
            );
        }
    }

    /**
     * Pending rows with a queued change older than $before: their message was probably lost.
     *
     * @return list<SyncStateRecord>
     */
    public function findStalePending(\DateTimeImmutable $before, int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM `' . self::TABLE . '`
             WHERE `status` = :status AND `pending_hash` IS NOT NULL AND `queued_at` < :before
             ORDER BY `queued_at` LIMIT ' . max(1, $limit),
            ['status' => SyncStatus::Pending->value, 'before' => self::date($before)],
        );

        return array_map(SyncStateRecord::fromRow(...), $rows);
    }

    /**
     * Failed rows of a connection that are still retried; with $includeGivenUp also the given-up ones.
     *
     * @return list<SyncStateRecord>
     */
    public function findFailed(string $connectionId, ?SyncEntity $entity, bool $includeGivenUp, int $limit): array
    {
        $sql = 'SELECT * FROM `' . self::TABLE . '` WHERE `connection_id` = :connectionId AND `status` = :status';
        $parameters = ['connectionId' => Uuid::fromHexToBytes($connectionId), 'status' => SyncStatus::Failed->value];
        if (!$includeGivenUp) {
            $sql .= ' AND `next_attempt_at` IS NOT NULL';
        }
        if ($entity !== null) {
            $sql .= ' AND `entity_name` = :entity';
            $parameters['entity'] = $entity->value;
        }

        $rows = $this->connection->fetchAllAssociative($sql . ' ORDER BY `updated_at` LIMIT ' . max(1, $limit), $parameters);

        return array_map(SyncStateRecord::fromRow(...), $rows);
    }

    /**
     * Number of rows findFailed() would return without a limit.
     */
    public function countFailed(string $connectionId, ?SyncEntity $entity, bool $includeGivenUp): int
    {
        $sql = 'SELECT COUNT(*) FROM `' . self::TABLE . '` WHERE `connection_id` = :connectionId AND `status` = :status';
        $parameters = ['connectionId' => Uuid::fromHexToBytes($connectionId), 'status' => SyncStatus::Failed->value];
        if (!$includeGivenUp) {
            $sql .= ' AND `next_attempt_at` IS NOT NULL';
        }
        if ($entity !== null) {
            $sql .= ' AND `entity_name` = :entity';
            $parameters['entity'] = $entity->value;
        }
        $count = $this->connection->fetchOne($sql, $parameters);

        return is_numeric($count) ? (int) $count : 0;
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
     * Links a record to an object that already exists in ActiveCampaign (migration from another
     * integration). Insert or keep: a row that already has a remote id is never changed (false). The
     * row has no sent payload, so the next sync updates the remote object instead of creating one; with
     * $skipReason it is skipped instead (the record must not be sent). References are merged.
     *
     * @param array<string, mixed> $remoteRefs
     *
     * @return bool whether the row was written
     */
    public function seedRemote(SyncStateKey $key, ?string $remoteId, array $remoteRefs, \DateTimeImmutable $now, ?string $skipReason = null): bool
    {
        if ($this->find($key)?->remoteId !== null) {
            return false;
        }

        $values = $this->insertValues($key, $now) + [
            'remote_id' => $remoteId,
            'remote_refs' => json_encode((object) $remoteRefs, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION),
            'status' => $skipReason === null ? SyncStatus::Pending->value : SyncStatus::Skipped->value,
            'last_error_code' => $skipReason === null ? null : mb_substr($skipReason, 0, 64),
        ];

        try {
            $this->upsert($values, <<<'SQL'
                `remote_refs` = JSON_MERGE_PATCH(COALESCE(`remote_refs`, '{}'), VALUES(`remote_refs`)),
                `remote_id` = COALESCE(`remote_id`, VALUES(`remote_id`)),
                `payload_hash` = IF(`remote_id` <=> VALUES(`remote_id`), NULL, `payload_hash`),
                `status` = IF(VALUES(`status`) = 'skipped', 'skipped', `status`),
                `last_error_code` = IF(VALUES(`status`) = 'skipped', VALUES(`last_error_code`), `last_error_code`),
                `updated_at` = VALUES(`created_at`)
                SQL);
        } catch (ForeignKeyConstraintViolationException) {
            // the record was deleted meanwhile
            return false;
        }

        return true;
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
     * Forgets the sent payloads of single records (administration "resend", forced resync runs), so
     * that the next processing sends them again.
     *
     * @param list<string>     $entityIds hex ids
     * @param list<RemoteType> $remoteTypes empty: every remote type
     *
     * @return int number of rows reset
     */
    public function resetEntities(SyncEntity $entity, array $entityIds, string $connectionId, array $remoteTypes = []): int
    {
        $reset = 0;
        foreach (array_chunk($entityIds, self::CHUNK_SIZE) as $chunk) {
            $sql = 'UPDATE `' . self::TABLE . '`
                    SET `payload_hash` = NULL, `pending_hash` = NULL, `status` = :status, `attempts` = 0,
                        `last_error_code` = NULL, `last_error` = NULL, `next_attempt_at` = NULL, `updated_at` = :now
                    WHERE `connection_id` = :connectionId AND `entity_name` = :entity AND `entity_id` IN (:ids)';
            $parameters = [
                'status' => SyncStatus::Pending->value,
                'now' => self::date(new \DateTimeImmutable()),
                'connectionId' => Uuid::fromHexToBytes($connectionId),
                'entity' => $entity->value,
                'ids' => Uuid::fromHexToBytesList($chunk),
            ];
            $types = ['ids' => ArrayParameterType::BINARY];
            if ($remoteTypes !== []) {
                $sql .= ' AND `remote_type` IN (:remoteTypes)';
                $parameters['remoteTypes'] = array_map(static fn (RemoteType $type): string => $type->value, $remoteTypes);
                $types['remoteTypes'] = ArrayParameterType::STRING;
            }
            $reset += (int) $this->connection->executeStatement($sql, $parameters, $types);
        }

        return $reset;
    }

    /**
     * @param list<string> $ids sync state row ids (hex)
     *
     * @return list<SyncStateRecord>
     */
    public function findByIds(array $ids): array
    {
        $records = [];
        foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT * FROM `' . self::TABLE . '` WHERE `id` IN (:ids)',
                ['ids' => Uuid::fromHexToBytesList($chunk)],
                ['ids' => ArrayParameterType::BINARY],
            );
            $records = [...$records, ...array_map(SyncStateRecord::fromRow(...), $rows)];
        }

        return $records;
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

    private static function decide(?SyncStateRecord $record, string $hash, \DateTimeImmutable $coalesceAfter): ChangeDecision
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

        if ($record->status === SyncStatus::Pending && $record->pendingHash !== null
            && $record->queuedAt !== null && $record->queuedAt > $coalesceAfter) {
            return ChangeDecision::Coalesced;
        }

        return ChangeDecision::Enqueue;
    }

    /**
     * @param array<string, string> $hashes
     */
    private function upsertPending(SyncEntity $entity, RemoteType $remoteType, string $connectionId, array $hashes, \DateTimeImmutable $now, bool $enqueue): void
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
                $enqueue
                    ? '`pending_hash` = VALUES(`pending_hash`), `status` = VALUES(`status`), `queued_at` = VALUES(`queued_at`),
                       `attempts` = 0, `next_attempt_at` = NULL, `updated_at` = VALUES(`created_at`)'
                    : '`pending_hash` = VALUES(`pending_hash`), `updated_at` = VALUES(`created_at`)',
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

    /**
     * Dates are stored in UTC like every DAL date, whatever the PHP or MySQL time zone is. The
     * store never uses SQL NOW(): MySQL may run in the server's local time zone.
     */
    private static function date(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
