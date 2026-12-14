<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Metadata\Remote;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Cache of named ActiveCampaign objects per connection and kind (table activecampaign_remote_metadata,
 * plain SQL). Read by the administration only; nothing that is sent to ActiveCampaign depends on it.
 */
final readonly class RemoteMetadataStore
{
    public const TABLE = 'activecampaign_remote_metadata';
    public const MAX_RESULTS = 500;

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * Replaces every cached object of the kind in one transaction.
     *
     * @param list<RemoteMetadataItem> $items
     */
    public function replace(string $connectionId, RemoteMetadataKind $kind, array $items, \DateTimeImmutable $now): void
    {
        $id = Uuid::fromHexToBytes($connectionId);
        $refreshedAt = $now->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        $this->connection->transactional(static function (Connection $connection) use ($id, $kind, $items, $refreshedAt): void {
            $connection->executeStatement('DELETE FROM `' . self::TABLE . '` WHERE `connection_id` = ? AND `kind` = ?', [$id, $kind->value]);
            foreach ($items as $item) {
                $connection->executeStatement(
                    'INSERT INTO `' . self::TABLE . '` (`connection_id`, `kind`, `remote_id`, `name`, `status`, `parent_remote_id`, `refreshed_at`) VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `status` = VALUES(`status`), `parent_remote_id` = VALUES(`parent_remote_id`)',
                    [$id, $kind->value, $item->id, mb_substr($item->name, 0, 255), $item->status, $item->parentId, $refreshedAt],
                );
            }
        });
    }

    /**
     * @return list<RemoteMetadataItem> ordered by name, optionally filtered by a part of the name or the id
     */
    public function all(string $connectionId, RemoteMetadataKind $kind, string $search = ''): array
    {
        $sql = 'SELECT `remote_id`, `name`, `status`, `parent_remote_id` FROM `' . self::TABLE . '` WHERE `connection_id` = :id AND `kind` = :kind';
        $parameters = ['id' => Uuid::fromHexToBytes($connectionId), 'kind' => $kind->value];
        if (trim($search) !== '') {
            $sql .= ' AND (`name` LIKE :search OR `remote_id` = :exact)';
            $parameters['search'] = '%' . addcslashes(trim($search), '%_\\') . '%';
            $parameters['exact'] = trim($search);
        }
        $rows = $this->connection->fetchAllAssociative($sql . ' ORDER BY `name`, `remote_id` LIMIT ' . self::MAX_RESULTS, $parameters);

        return array_map(static fn (array $row): RemoteMetadataItem => new RemoteMetadataItem(
            \is_scalar($row['remote_id']) ? (string) $row['remote_id'] : '',
            \is_scalar($row['name']) ? (string) $row['name'] : '',
            \is_scalar($row['status']) ? (string) $row['status'] : null,
            \is_scalar($row['parent_remote_id']) ? (string) $row['parent_remote_id'] : null,
        ), $rows);
    }

    public function find(string $connectionId, RemoteMetadataKind $kind, string $remoteId): ?RemoteMetadataItem
    {
        $row = $this->connection->fetchAssociative(
            'SELECT `remote_id`, `name`, `status`, `parent_remote_id` FROM `' . self::TABLE . '` WHERE `connection_id` = ? AND `kind` = ? AND `remote_id` = ?',
            [Uuid::fromHexToBytes($connectionId), $kind->value, $remoteId],
        );

        return $row === false ? null : new RemoteMetadataItem(
            \is_scalar($row['remote_id']) ? (string) $row['remote_id'] : '',
            \is_scalar($row['name']) ? (string) $row['name'] : '',
            \is_scalar($row['status']) ? (string) $row['status'] : null,
            \is_scalar($row['parent_remote_id']) ? (string) $row['parent_remote_id'] : null,
        );
    }

    public function refreshedAt(string $connectionId, RemoteMetadataKind $kind): ?\DateTimeImmutable
    {
        $value = $this->connection->fetchOne(
            'SELECT MAX(`refreshed_at`) FROM `' . self::TABLE . '` WHERE `connection_id` = ? AND `kind` = ?',
            [Uuid::fromHexToBytes($connectionId), $kind->value],
        );

        return \is_string($value) ? new \DateTimeImmutable($value, new \DateTimeZone('UTC')) : null;
    }
}
