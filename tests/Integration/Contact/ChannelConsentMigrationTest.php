<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Contact;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Migration\Migration1799280000AddChannelConsents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Test\TestCaseBase\KernelTestBehaviour;

/**
 * Runs without a wrapping transaction: CREATE TABLE commits implicitly in MySQL.
 */
#[CoversClass(Migration1799280000AddChannelConsents::class)]
final class ChannelConsentMigrationTest extends TestCase
{
    use KernelTestBehaviour;

    public function testMigrationIsIdempotent(): void
    {
        $migration = new Migration1799280000AddChannelConsents();
        $migration->update($this->db());
        $migration->update($this->db());

        static::assertNotFalse($this->db()->fetchOne('SHOW TABLES LIKE ?', ['activecampaign_channel_consent']));
        static::assertSame(['sales_channel_id', 'email', 'channel'], $this->db()->fetchFirstColumn(
            'SELECT `COLUMN_NAME` FROM `information_schema`.`STATISTICS`
             WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `INDEX_NAME` = ? ORDER BY `SEQ_IN_INDEX`',
            ['activecampaign_channel_consent', 'uniq.activecampaign_channel_consent.address_channel'],
        ));
        static::assertEquals(1, $this->db()->fetchOne(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['activecampaign_connection', 'channel_consent_settings'],
        ));
    }

    private function db(): Connection
    {
        $connection = static::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
