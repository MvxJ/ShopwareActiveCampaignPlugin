<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Tag\Remote;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Contact\Tag\TagPlan;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * activecampaign_remote_tag (plain SQL, removed with the connection).
 */
final readonly class RemoteTagStore implements TagIdStoreInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function find(string $connectionId, string $nameLower): ?int
    {
        $id = $this->connection->fetchOne(
            'SELECT `tag_id` FROM `activecampaign_remote_tag` WHERE `connection_id` = ? AND `name_lower` = ?',
            [Uuid::fromHexToBytes($connectionId), $nameLower],
        );

        return is_numeric($id) ? (int) $id : null;
    }

    public function save(string $connectionId, int $tagId, string $name): void
    {
        $this->connection->executeStatement(
            'INSERT INTO `activecampaign_remote_tag` (`connection_id`, `name_lower`, `tag_id`, `name`, `fetched_at`) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE `tag_id` = VALUES(`tag_id`), `name` = VALUES(`name`), `fetched_at` = VALUES(`fetched_at`)',
            [
                Uuid::fromHexToBytes($connectionId),
                TagPlan::key($name),
                $tagId,
                mb_substr($name, 0, 255),
                (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            ],
        );
    }

    public function forget(string $connectionId, string $nameLower): void
    {
        $this->connection->executeStatement(
            'DELETE FROM `activecampaign_remote_tag` WHERE `connection_id` = ? AND `name_lower` = ?',
            [Uuid::fromHexToBytes($connectionId), $nameLower],
        );
    }
}
