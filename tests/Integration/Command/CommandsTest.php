<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Command;

use Mvx\ActiveCampaign\Admin\Controller\HealthController;
use Mvx\ActiveCampaign\Command\ApiTestCommand;
use Mvx\ActiveCampaign\Command\HealthCommand;
use Mvx\ActiveCampaign\Command\MetadataRefreshCommand;
use Mvx\ActiveCampaign\Command\StatusCommand;
use Mvx\ActiveCampaign\Command\SyncFullCommand;
use Mvx\ActiveCampaign\Command\SyncRetryFailedCommand;
use Mvx\ActiveCampaign\Health\ConnectionHealthMonitor;
use Mvx\ActiveCampaign\Health\HealthChecker;
use Mvx\ActiveCampaign\Sync\Metadata\RefreshMetadataMessage;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\Resync\ConnectionResyncMessage;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Connection\FakeActiveCampaign;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\KernelLifecycleManager;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(ApiTestCommand::class)]
#[CoversClass(StatusCommand::class)]
#[CoversClass(HealthCommand::class)]
#[CoversClass(SyncFullCommand::class)]
#[CoversClass(SyncRetryFailedCommand::class)]
#[CoversClass(MetadataRefreshCommand::class)]
#[CoversClass(HealthController::class)]
#[CoversClass(ConnectionHealthMonitor::class)]
final class CommandsTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    private const COMMANDS = [
        'mvx-active-campaign:api:test', 'mvx-active-campaign:connection:test', 'mvx-active-campaign:status', 'mvx-active-campaign:health',
        'mvx-active-campaign:sync:full', 'mvx-active-campaign:sync:retry-failed', 'mvx-active-campaign:metadata:refresh',
        'mvx-active-campaign:webhooks:refresh', 'mvx-active-campaign:webhooks:register', 'mvx-active-campaign:cleanup-remote',
        'mvx-active-campaign:privacy:erase',
    ];

    protected function setUp(): void
    {
        $this->setUpIndexing([TestDefaults::SALES_CHANNEL]);
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testEveryCommandHasHelpAndDocumentsItsExitCodes(): void
    {
        $application = new Application(KernelLifecycleManager::getKernel());
        $application->setAutoExit(false);
        $registered = array_keys($application->all('mvx-active-campaign'));
        foreach (self::COMMANDS as $name) {
            static::assertContains($name, $registered);
        }

        foreach ($registered as $name) {
            $tester = new ApplicationTester($application);
            static::assertSame(0, $tester->run(['command' => $name, '--help' => true]), $name);
            static::assertStringContainsString('Usage:', $tester->getDisplay(), $name);
            static::assertStringContainsString('Exit codes', $tester->getDisplay(), $name);
        }
    }

    public function testInvalidOptionsReturnInvalid(): void
    {
        static::assertSame(2, $this->command('mvx-active-campaign:api:test')->execute([]), 'old behaviour without --url');
        static::assertSame(2, $this->command('mvx-active-campaign:connection:test')->execute(['--url' => 'https://x.api-us1.com', '--all' => true]));
        static::assertSame(2, $this->command('mvx-active-campaign:status')->execute(['--format' => 'xml']));
        static::assertSame(2, $this->command('mvx-active-campaign:status')->execute(['--connection' => 'nope']));
        static::assertSame(2, $this->command('mvx-active-campaign:sync:full')->execute(['--type' => ['nope']]));
        static::assertSame(2, $this->command('mvx-active-campaign:sync:full')->execute(['--sales-channel' => Uuid::randomHex()]));
        static::assertSame(2, $this->command('mvx-active-campaign:sync:retry-failed')->execute(['--entity' => 'nope']));
        static::assertSame(2, $this->command('mvx-active-campaign:metadata:refresh')->execute(['--connection' => 'nope']));
        static::assertSame(3, $this->command('mvx-active-campaign:health')->execute(['--max-age' => 'x']));
        static::assertCount(0, $this->memoryTransport(QueueName::BULK)->getSent());
    }

    public function testConnectionTestRecordsTheResultOfStoredCredentials(): void
    {
        $tester = $this->command('mvx-active-campaign:connection:test');
        static::assertSame(0, $tester->execute(['--connection' => $this->connectionId, '--format' => 'json']));
        $result = self::decode($tester->getDisplay());
        static::assertSame('ok', self::at($result, 'connections', 0, 'status'));

        $this->activeCampaign->override('GET', 'users/me', new MockResponse('{"message":"no"}', ['http_code' => 403]));
        static::assertSame(1, $tester->execute(['--connection' => $this->connectionId]));
        static::assertSame('invalid_credentials', $this->connectionRow($this->connectionId)['status']);
    }

    public function testStatusShowsQueueAndErrorsPerConnection(): void
    {
        $now = new \DateTimeImmutable();
        $this->store()->markFailed($this->key(SyncEntity::Customer, $this->newCustomerId(), $this->connectionId), 'http_500', 'Server error', $now->modify('+1 hour'), $now);
        $this->store()->markFailed($this->key(SyncEntity::Customer, $this->newCustomerId(), $this->connectionId), 'http_422', 'Invalid', null, $now);

        $tester = $this->command('mvx-active-campaign:status');
        static::assertSame(0, $tester->execute(['--connection' => $this->connectionId, '--format' => 'json']));
        $status = self::decode($tester->getDisplay());
        static::assertSame($this->connectionId, self::at($status, 'connections', 0, 'id'));
        static::assertSame(2, self::at($status, 'connections', 0, 'types', 'contact', 'failed'));
        static::assertSame(1, self::at($status, 'connections', 0, 'totals', 'givenUp'));
        static::assertArrayHasKey(QueueName::LIVE, (array) $status['queues']);
        static::assertSame('warning', self::at($status, 'health', 'level'), 'given-up record');

        static::assertSame(0, $tester->execute(['--sales-channel' => TestDefaults::SALES_CHANNEL]));
        static::assertStringContainsString('Failed (retrying)', $tester->getDisplay());
        static::assertStringContainsString('ACTIVECAMPAIGN WARNING', $tester->getDisplay());
    }

    public function testHealthExitCodes(): void
    {
        $health = $this->command('mvx-active-campaign:health');
        static::assertSame(0, $health->execute(['--connection' => $this->connectionId]));
        static::assertStringStartsWith('ACTIVECAMPAIGN OK', $health->getDisplay());

        $now = new \DateTimeImmutable();
        $this->store()->markFailed($this->key(SyncEntity::Customer, $this->newCustomerId(), $this->connectionId), 'http_500', 'x', $now->modify('+1 hour'), $now);
        static::assertSame(1, $health->execute(['--connection' => $this->connectionId, '--max-failed' => '0']));
        static::assertStringStartsWith('ACTIVECAMPAIGN WARNING', $health->getDisplay());

        $this->db()->executeStatement("UPDATE `activecampaign_connection` SET `status` = 'invalid_credentials' WHERE `id` = ?", [Uuid::fromHexToBytes($this->connectionId)]);
        static::assertSame(2, $health->execute(['--connection' => $this->connectionId, '--format' => 'json']));
        static::assertSame('critical', self::decode($health->getDisplay())['level']);
    }

    public function testHealthRouteAnswers503WhenCriticalAndNeedsTheReadPrivilege(): void
    {
        $browser = $this->getBrowser();
        $browser->request('GET', '/api/_action/mvx-active-campaign/health?connectionId=' . $this->connectionId);
        static::assertSame(200, $browser->getResponse()->getStatusCode(), (string) $browser->getResponse()->getContent());

        $this->db()->executeStatement("UPDATE `activecampaign_connection` SET `status` = 'credentials_unreadable' WHERE `id` = ?", [Uuid::fromHexToBytes($this->connectionId)]);
        $browser->request('GET', '/api/_action/mvx-active-campaign/health?connectionId=' . $this->connectionId);
        static::assertSame(503, $browser->getResponse()->getStatusCode());
        static::assertSame('critical', self::decode((string) $browser->getResponse()->getContent())['level']);

        $browser->request('GET', '/api/_action/mvx-active-campaign/health?maxAge=x');
        static::assertSame(400, $browser->getResponse()->getStatusCode());

        $this->resetBrowser();
        $restricted = $this->getBrowser(true, [], ['customer:read']);
        $restricted->request('GET', '/api/_action/mvx-active-campaign/health');
        static::assertSame(403, $restricted->getResponse()->getStatusCode());
    }

    public function testSyncFullDryRunQueuesNothingAndRunStartsAResync(): void
    {
        $runs = $this->runs(); // the sales channel assignment started an automatic run
        $tester = $this->command('mvx-active-campaign:sync:full');
        static::assertSame(0, $tester->execute(['--sales-channel' => TestDefaults::SALES_CHANNEL, '--type' => ['contact'], '--dry-run' => true, '--format' => 'json']));
        static::assertSame(['contact'], self::at(self::decode($tester->getDisplay()), 'connections', 0, 'types'));
        static::assertSame($runs, $this->runs());

        $tester->setInputs(['no']);
        static::assertSame(1, $tester->execute(['--connection' => $this->connectionId, '--force' => true]), 'declined confirmation');
        static::assertSame($runs, $this->runs());

        $this->resetIndexing();
        static::assertSame(0, $tester->execute(['--connection' => $this->connectionId, '--type' => ['contact'], '--force' => true], ['interactive' => false]));
        static::assertSame($runs + 1, $this->runs());
        $messages = array_filter($this->memoryTransport(QueueName::BULK)->getSent(), static fn ($envelope): bool => $envelope->getMessage() instanceof ConnectionResyncMessage);
        static::assertCount(1, $messages);
    }

    public function testRetryFailedRequeuesFailedRecords(): void
    {
        $now = new \DateTimeImmutable();
        $key = $this->key(SyncEntity::Customer, $this->newCustomerId(), $this->connectionId);
        $this->store()->markFailed($key, 'http_500', 'x', $now->modify('+1 hour'), $now);
        $this->resetIndexing();

        $tester = $this->command('mvx-active-campaign:sync:retry-failed');
        static::assertSame(0, $tester->execute(['--connection' => $this->connectionId, '--dry-run' => true, '--format' => 'json']));
        static::assertSame(1, self::at(self::decode($tester->getDisplay()), 'connections', 0, 'failed'));
        static::assertCount(0, $this->syncMessages());

        static::assertSame(0, $tester->execute(['--connection' => $this->connectionId, '--entity' => 'customer']));
        static::assertSame(SyncStatus::Pending, $this->store()->find($key)?->status);
        static::assertCount(1, $this->syncMessages());
    }

    public function testMetadataRefreshRunsNowOrQueues(): void
    {
        foreach (['lists', 'automations', 'scores', 'users'] as $resource) {
            $this->activeCampaign->override('GET', $resource, FakeActiveCampaign::json([$resource => [], 'meta' => ['total' => '0']]));
        }
        $tester = $this->command('mvx-active-campaign:metadata:refresh');
        static::assertSame(0, $tester->execute(['--connection' => $this->connectionId, '--format' => 'json']), $tester->getDisplay());
        static::assertSame('refreshed', self::at(self::decode($tester->getDisplay()), 'connections', 0, 'result'));
        static::assertNotSame([], $this->activeCampaign->requestsTo($this->host()));

        static::assertSame(0, $tester->execute(['--connection' => $this->connectionId, '--queue' => true]));
        $queued = array_filter($this->memoryTransport(QueueName::LIVE)->getSent(), static fn ($envelope): bool => $envelope->getMessage() instanceof RefreshMetadataMessage);
        static::assertCount(1, $queued);

        static::assertSame(1, $tester->execute(['--connection' => Uuid::randomHex()]), 'unknown connection');
    }

    public function testOutageIsAlertedOnceAndRecoveryIsAnnounced(): void
    {
        $config = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $config);
        $config->set('MvxActiveCampaign.config.healthAlertMinutes', 30);
        $monitor = static::getContainer()->get(ConnectionHealthMonitor::class);
        static::assertInstanceOf(ConnectionHealthMonitor::class, $monitor);
        $start = new \DateTimeImmutable();

        static::assertSame('healthy', $monitor->run($start)[$this->connectionId] ?? null);
        static::assertCount(0, $this->usersMeRequests(), 'a healthy connection is not probed');

        $this->activeCampaign->override('GET', 'users/me', new MockResponse('', ['error' => 'Could not resolve host']));
        $this->db()->executeStatement("UPDATE `activecampaign_connection` SET `status` = 'unreachable' WHERE `id` = ?", [Uuid::fromHexToBytes($this->connectionId)]);
        static::assertSame('unhealthy', $monitor->run($start)[$this->connectionId] ?? null);
        static::assertNotNull($this->connectionRow($this->connectionId)['unhealthy_since']);
        static::assertSame('unhealthy', $monitor->run($start->modify('+29 minutes'))[$this->connectionId] ?? null);
        static::assertSame(0, $this->notifications());

        static::assertSame('alerted', $monitor->run($start->modify('+31 minutes'))[$this->connectionId] ?? null);
        static::assertSame('unhealthy', $monitor->run($start->modify('+36 minutes'))[$this->connectionId] ?? null);
        static::assertSame(1, $this->notifications(), 'alerted once');
        static::assertSame(1, $this->countRows("SELECT COUNT(*) FROM `activecampaign_log` WHERE `code` = 'connection_outage' AND `level` = 'critical' AND `connection_id` = ?", [Uuid::fromHexToBytes($this->connectionId)]));

        FakeActiveCampaign::install(static::getContainer())->account($this->host(), self::TOKEN);
        static::assertSame('recovered', $monitor->run($start->modify('+41 minutes'))[$this->connectionId] ?? null);
        static::assertSame(2, $this->notifications());
        $row = $this->connectionRow($this->connectionId);
        static::assertNull($row['unhealthy_since']);
        static::assertNull($row['health_alerted_at']);
        static::assertSame('ok', $row['status']);
        $checker = static::getContainer()->get(HealthChecker::class);
        static::assertInstanceOf(HealthChecker::class, $checker);
        static::assertSame(30, $checker->alertMinutes());
    }

    public function testDestructiveCommandsAskForConfirmation(): void
    {
        $erase = $this->command('mvx-active-campaign:privacy:erase');
        $erase->setInputs(['no']);
        static::assertSame(1, $erase->execute(['--email' => 'nobody@example.com']));
        static::assertStringContainsString('Aborted', $erase->getDisplay());

        $cleanup = $this->command('mvx-active-campaign:cleanup-remote');
        $cleanup->setInputs(['no']);
        static::assertSame(1, $cleanup->execute(['--connection' => $this->connectionId]));
        static::assertSame(0, $cleanup->execute(['--connection' => $this->connectionId, '--force' => true]));
    }

    private function command(string $name): CommandTester
    {
        $application = new Application(KernelLifecycleManager::getKernel());

        return new CommandTester($application->find($name));
    }

    private function runs(): int
    {
        return $this->countRows('SELECT COUNT(*) FROM `activecampaign_sync_run` WHERE `connection_id` = ?', [Uuid::fromHexToBytes($this->connectionId)]);
    }

    private function notifications(): int
    {
        return $this->countRows("SELECT COUNT(*) FROM `notification` WHERE `message` LIKE '%Test connection%'");
    }

    /**
     * @return list<mixed>
     */
    private function usersMeRequests(): array
    {
        return array_values(array_filter($this->activeCampaign->requests, static fn (array $request): bool => $request['path'] === 'users/me'));
    }

    private function host(): string
    {
        $host = parse_url(\is_string($url = $this->connectionRow($this->connectionId)['api_url']) ? $url : '', \PHP_URL_HOST);

        return \is_string($host) ? $host : '';
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(string $json): array
    {
        $decoded = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        static::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private static function at(mixed $data, string|int ...$path): mixed
    {
        foreach ($path as $key) {
            if (!\is_array($data) || !\array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }

        return $data;
    }
}
