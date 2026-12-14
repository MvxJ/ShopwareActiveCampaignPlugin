<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Connection;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\Write\ConnectionInput;
use Mvx\ActiveCampaign\Connection\Write\ConnectionWriter;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Helpers for tests that need connections and sales channels. Uses the sales channels of the test
 * database.
 */
trait ConnectionTestBehaviour
{
    private function db(): Connection
    {
        $connection = static::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    /**
     * @return list<string>
     */
    private function salesChannelIds(int $count): array
    {
        $ids = $this->db()->fetchFirstColumn('SELECT LOWER(HEX(`id`)) FROM `sales_channel` ORDER BY `created_at`, `id` LIMIT ' . $count);
        static::assertCount($count, $ids, 'The test database needs at least ' . $count . ' sales channels.');

        return array_values(array_filter($ids, 'is_string'));
    }

    /**
     * @param list<mixed> $parameters
     */
    private function countRows(string $sql, array $parameters = []): int
    {
        $count = $this->db()->fetchOne($sql, $parameters);
        static::assertTrue(is_numeric($count));

        return (int) $count;
    }

    private function writer(): ConnectionWriter
    {
        $writer = static::getContainer()->get(ConnectionWriter::class);
        static::assertInstanceOf(ConnectionWriter::class, $writer);

        return $writer;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function saveConnection(array $data): string
    {
        return $this->writer()->save(ConnectionInput::fromArray($data + ['name' => 'Test connection']), Context::createDefaultContext())->id;
    }

    /**
     * @return array<string, mixed>
     */
    private function connectionRow(string $id): array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM `activecampaign_connection` WHERE `id` = ?', [Uuid::fromHexToBytes($id)]);
        static::assertIsArray($row);

        return $row;
    }

    private function connectionExists(string $id): bool
    {
        return $this->db()->fetchOne('SELECT 1 FROM `activecampaign_connection` WHERE `id` = ?', [Uuid::fromHexToBytes($id)]) !== false;
    }
}
