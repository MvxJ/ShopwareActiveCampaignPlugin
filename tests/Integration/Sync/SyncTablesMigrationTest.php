<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Sync;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Migration\Migration1797292800CreateSyncTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Test\TestCaseBase\KernelTestBehaviour;

/**
 * Runs without a wrapping transaction: CREATE TABLE commits implicitly in MySQL.
 */
#[CoversClass(Migration1797292800CreateSyncTables::class)]
final class SyncTablesMigrationTest extends TestCase
{
    use KernelTestBehaviour;

    private const TABLES = ['activecampaign_sync_state', 'activecampaign_field_mapping', 'activecampaign_list_mapping', 'activecampaign_tag_rule'];

    public function testMigrationIsIdempotentAndCreatesTheIndexes(): void
    {
        $migration = new Migration1797292800CreateSyncTables();
        $migration->update($this->db());
        $migration->update($this->db());

        foreach (self::TABLES as $table) {
            static::assertNotFalse($this->db()->fetchOne('SHOW TABLES LIKE ?', [$table]));
        }

        $indexes = $this->db()->fetchFirstColumn(
            'SELECT DISTINCT `INDEX_NAME` FROM `information_schema`.`STATISTICS`
             WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ?',
            ['activecampaign_sync_state'],
        );
        foreach (['uniq.activecampaign_sync_state.entity', 'idx.activecampaign_sync_state.retry', 'idx.activecampaign_sync_state.remote', 'idx.activecampaign_sync_state.connection_status'] as $index) {
            static::assertContains($index, $indexes);
        }

        $uniqueColumns = $this->db()->fetchFirstColumn(
            'SELECT `COLUMN_NAME` FROM `information_schema`.`STATISTICS`
             WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `INDEX_NAME` = ? ORDER BY `SEQ_IN_INDEX`',
            ['activecampaign_sync_state', 'uniq.activecampaign_sync_state.entity'],
        );
        static::assertSame(['entity_name', 'entity_id', 'connection_id', 'remote_type'], $uniqueColumns);
    }

    private function db(): Connection
    {
        $connection = static::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
