<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Remote;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Cache of the ActiveCampaign custom fields of a connection (table activecampaign_remote_field,
 * plain SQL, no DAL). Read by the administration and when fields are created; payload builders
 * never read it, so a refresh never changes payload hashes.
 */
final readonly class RemoteFieldStore
{
    public const TABLE = 'activecampaign_remote_field';

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * Replaces every cached field of the connection in one transaction.
     *
     * @param list<RemoteField> $fields
     */
    public function replace(string $connectionId, array $fields, \DateTimeImmutable $now): void
    {
        $id = Uuid::fromHexToBytes($connectionId);
        $fetchedAt = $now->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        $this->connection->transactional(function (Connection $connection) use ($id, $fields, $fetchedAt): void {
            $connection->executeStatement('DELETE FROM `' . self::TABLE . '` WHERE `connection_id` = ?', [$id]);
            foreach ($fields as $field) {
                $this->insert($connection, $id, $field, $fetchedAt);
            }
        });
    }

    /**
     * Adds or replaces one field (after a create or an option sync).
     */
    public function save(string $connectionId, RemoteField $field, \DateTimeImmutable $now): void
    {
        $id = Uuid::fromHexToBytes($connectionId);
        $fetchedAt = $now->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $this->connection->transactional(function (Connection $connection) use ($id, $field, $fetchedAt): void {
            $connection->executeStatement('DELETE FROM `' . self::TABLE . '` WHERE `connection_id` = ? AND `remote_id` = ?', [$id, $field->id]);
            $this->insert($connection, $id, $field, $fetchedAt);
        });
    }

    /**
     * @return array<int, RemoteField> keyed by field id, ordered by title
     */
    public function all(string $connectionId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `remote_id`, `title`, `type`, `perstag`, `options`, `list_ids` FROM `' . self::TABLE . '`
             WHERE `connection_id` = ? ORDER BY `title`, `remote_id`',
            [Uuid::fromHexToBytes($connectionId)],
        );

        $fields = [];
        foreach ($rows as $row) {
            $options = [];
            foreach (self::json($row['options']) as $option) {
                if (\is_array($option) && \is_scalar($option['value'] ?? null)) {
                    $options[(string) $option['value']] = \is_scalar($option['label'] ?? null) ? (string) $option['label'] : (string) $option['value'];
                }
            }
            $field = new RemoteField(
                is_numeric($row['remote_id']) ? (int) $row['remote_id'] : 0,
                \is_string($row['title']) ? $row['title'] : '',
                FieldType::tryFrom(\is_string($row['type']) ? $row['type'] : ''),
                \is_string($row['perstag']) ? $row['perstag'] : '',
                $options,
                array_values(array_map('intval', array_filter(self::json($row['list_ids']), 'is_numeric'))),
            );
            $fields[$field->id] = $field;
        }

        return $fields;
    }

    public function find(string $connectionId, int $fieldId): ?RemoteField
    {
        return $this->all($connectionId)[$fieldId] ?? null;
    }

    public function findByPerstag(string $connectionId, string $perstag): ?RemoteField
    {
        foreach ($this->all($connectionId) as $field) {
            if (Perstag::equals($field->perstag, $perstag)) {
                return $field;
            }
        }

        return null;
    }

    public function lastFetchedAt(string $connectionId): ?\DateTimeImmutable
    {
        $value = $this->connection->fetchOne(
            'SELECT MAX(`fetched_at`) FROM `' . self::TABLE . '` WHERE `connection_id` = ?',
            [Uuid::fromHexToBytes($connectionId)],
        );

        return \is_string($value) ? new \DateTimeImmutable($value, new \DateTimeZone('UTC')) : null;
    }

    private function insert(Connection $connection, string $connectionId, RemoteField $field, string $fetchedAt): void
    {
        $data = $field->toArray();
        $connection->insert(self::TABLE, [
            'connection_id' => $connectionId,
            'remote_id' => $field->id,
            'title' => mb_substr($field->title, 0, 255),
            'type' => $field->type->value ?? '',
            'perstag' => mb_substr($field->perstag, 0, 255),
            'options' => json_encode($data['options'], \JSON_THROW_ON_ERROR),
            'list_ids' => json_encode($field->listIds, \JSON_THROW_ON_ERROR),
            'fetched_at' => $fetchedAt,
        ]);
    }

    /**
     * @return array<mixed>
     */
    private static function json(mixed $value): array
    {
        $decoded = \is_string($value) ? json_decode($value, true) : null;

        return \is_array($decoded) ? $decoded : [];
    }
}
