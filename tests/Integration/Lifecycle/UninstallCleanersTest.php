<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Lifecycle;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Lifecycle\Uninstall\UninstallCleanerFactory;
use Mvx\ActiveCampaign\Migration\Migration1798156800AddFormDoubleOptInMail;
use Mvx\ActiveCampaign\MvxActiveCampaign;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Migration\MigrationCollection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\KernelPluginCollection;
use Shopware\Core\Framework\Test\TestCaseBase\KernelTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Runs without a wrapping transaction: DROP TABLE commits implicitly in MySQL. The plugin tables
 * dropped by a full uninstall are created again afterwards.
 */
#[CoversClass(MvxActiveCampaign::class)]
#[CoversClass(UninstallCleanerFactory::class)]
final class UninstallCleanersTest extends TestCase
{
    use KernelTestBehaviour;

    private const PROBE_TABLE = 'activecampaign_uninstall_probe';
    private const CONFIG_KEY = 'MvxActiveCampaign.integrationProbe.value';
    private const TASK_CLASS = 'Mvx\\ActiveCampaign\\Tests\\IntegrationProbeTask';

    private Connection $connection;

    protected function setUp(): void
    {
        $connection = static::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->removeSeeds();
    }

    protected function tearDown(): void
    {
        $this->removeSeeds();
        $this->recreatePluginTables();
    }

    public function testKeepUserDataLeavesEverythingInPlace(): void
    {
        $this->seed();

        $this->plugin()->uninstall($this->uninstallContext(true));

        static::assertSame(1, $this->configRows());
        static::assertSame(1, $this->taskRows());
        static::assertSame([1, 1], $this->formMailRows());
    }

    public function testPluginUninstallRemovesConfigurationAndScheduledTasks(): void
    {
        $this->seed();

        $this->plugin()->uninstall($this->uninstallContext(false));

        static::assertSame(0, $this->configRows());
        static::assertSame(0, $this->taskRows());
        static::assertSame([0, 0], $this->formMailRows(), 'the double opt-in mail type and its flow are removed');
    }

    public function testCleanerChainDropsListedTables(): void
    {
        $this->seed();

        UninstallCleanerFactory::create(static::getContainer(), [self::PROBE_TABLE])
            ->clean($this->uninstallContext(false));

        static::assertFalse($this->tableExists());
        static::assertSame(0, $this->configRows());
        static::assertSame(0, $this->taskRows());
    }

    private function plugin(): MvxActiveCampaign
    {
        $plugins = static::getContainer()->get(KernelPluginCollection::class);
        static::assertInstanceOf(KernelPluginCollection::class, $plugins);
        $plugin = $plugins->get(MvxActiveCampaign::class);
        static::assertInstanceOf(MvxActiveCampaign::class, $plugin);

        return $plugin;
    }

    private function uninstallContext(bool $keepUserData): UninstallContext
    {
        return new UninstallContext(
            $this->plugin(),
            Context::createDefaultContext(),
            '6.7.0.0',
            '0.1.0',
            $this->createStub(MigrationCollection::class),
            $keepUserData,
        );
    }

    private function seed(): void
    {
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        $this->connection->insert('system_config', [
            'id' => Uuid::randomBytes(),
            'configuration_key' => self::CONFIG_KEY,
            'configuration_value' => '{"_value":"probe"}',
            'sales_channel_id' => null,
            'created_at' => $now,
        ]);

        $this->connection->insert('scheduled_task', [
            'id' => Uuid::randomBytes(),
            'name' => 'mvx_active_campaign.integration_probe',
            'scheduled_task_class' => self::TASK_CLASS,
            'run_interval' => 3600,
            'default_run_interval' => 3600,
            'status' => 'scheduled',
            'next_execution_time' => $now,
            'created_at' => $now,
        ]);

        $this->connection->executeStatement(\sprintf('CREATE TABLE IF NOT EXISTS `%s` (id INT PRIMARY KEY)', self::PROBE_TABLE));
    }

    private function removeSeeds(): void
    {
        $this->connection->executeStatement('DELETE FROM system_config WHERE configuration_key = ?', [self::CONFIG_KEY]);
        $this->connection->executeStatement('DELETE FROM scheduled_task WHERE scheduled_task_class = ?', [self::TASK_CLASS]);
        $this->connection->executeStatement(\sprintf('DROP TABLE IF EXISTS `%s`', self::PROBE_TABLE));
    }

    /**
     * A full uninstall drops the plugin tables; later tests need them again.
     */
    private function recreatePluginTables(): void
    {
        $files = glob(__DIR__ . '/../../../src/Migration/Migration*.php') ?: [];
        sort($files);
        foreach ($files as $file) {
            $class = 'Mvx\\ActiveCampaign\\Migration\\' . basename($file, '.php');
            $migration = new $class();
            static::assertInstanceOf(MigrationStep::class, $migration);
            $migration->update($this->connection);
        }
    }

    /**
     * @return array{int, int} mail template types and flows of the CMS form double opt-in
     */
    private function formMailRows(): array
    {
        return [
            $this->countRows('SELECT COUNT(*) FROM mail_template_type WHERE technical_name = ?', Migration1798156800AddFormDoubleOptInMail::TEMPLATE_TYPE),
            $this->countRows('SELECT COUNT(*) FROM flow WHERE event_name = ?', Migration1798156800AddFormDoubleOptInMail::EVENT_NAME),
        ];
    }

    private function configRows(): int
    {
        return $this->countRows('SELECT COUNT(*) FROM system_config WHERE configuration_key = ?', self::CONFIG_KEY);
    }

    private function taskRows(): int
    {
        return $this->countRows('SELECT COUNT(*) FROM scheduled_task WHERE scheduled_task_class = ?', self::TASK_CLASS);
    }

    private function countRows(string $sql, string $parameter): int
    {
        $count = $this->connection->fetchOne($sql, [$parameter]);
        static::assertTrue(is_numeric($count));

        return (int) $count;
    }

    private function tableExists(): bool
    {
        return $this->connection->fetchOne('SHOW TABLES LIKE ?', [self::PROBE_TABLE]) !== false;
    }
}
