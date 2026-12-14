<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Connection;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Acceptance criterion 1: two sales channels talk to two different accounts, never to each other's.
 */
#[CoversClass(ConnectionResolver::class)]
#[CoversClass(ConnectionClientProvider::class)]
#[CoversClass(ConnectionModuleGate::class)]
final class TwoChannelIsolationTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IntegrationTestBehaviour;

    private const HOST_X = 'x.api-us1.com';
    private const TOKEN_X = 'token-of-account-x-000000';
    private const HOST_Y = 'y.api-us2.com';
    private const TOKEN_Y = 'token-of-account-y-111111';

    private FakeActiveCampaign $activeCampaign;

    private string $channelA;

    private string $channelB;

    private string $connectionX;

    protected function setUp(): void
    {
        $this->activeCampaign = FakeActiveCampaign::install(static::getContainer())
            ->account(self::HOST_X, self::TOKEN_X)
            ->account(self::HOST_Y, self::TOKEN_Y);

        [$this->channelA, $this->channelB] = $this->salesChannelIds(2);
        $this->connectionX = $this->saveConnection(['name' => 'X', 'apiUrl' => 'https://' . self::HOST_X, 'apiKey' => self::TOKEN_X, 'salesChannelIds' => [$this->channelA]]);
        $this->saveConnection(['name' => 'Y', 'apiUrl' => 'https://' . self::HOST_Y, 'apiKey' => self::TOKEN_Y, 'salesChannelIds' => [$this->channelB]]);
        $this->activeCampaign->requests = [];
    }

    public function testEachChannelOnlyReachesItsOwnAccount(): void
    {
        $this->clientFor($this->channelA)?->users()->me();
        $this->clientFor($this->channelB)?->users()->me();
        $this->clientFor($this->channelA)?->users()->me();

        $requests = array_map(static fn (array $r): array => [$r['host'], $r['token']], $this->activeCampaign->requests);
        static::assertSame([
            [self::HOST_X, self::TOKEN_X],
            [self::HOST_Y, self::TOKEN_Y],
            [self::HOST_X, self::TOKEN_X],
        ], $requests);
    }

    public function testChannelWithoutConnectionHasNoClient(): void
    {
        static::assertNull($this->clientFor(Uuid::randomHex()));
    }

    public function testInactiveConnectionDoesNotFallBackToAnotherAccount(): void
    {
        $repository = static::getContainer()->get('activecampaign_connection.repository');
        static::assertInstanceOf(EntityRepository::class, $repository);
        $repository->update([['id' => $this->connectionX, 'active' => false]], Context::createDefaultContext());

        static::assertNull($this->clientFor($this->channelA));
        static::assertNotNull($this->clientFor($this->channelB));
    }

    public function testGateCombinesConfigurationConnectionSwitchAndChannel(): void
    {
        $gate = static::getContainer()->get(ConnectionModuleGate::class);
        static::assertInstanceOf(ConnectionModuleGate::class, $gate);
        $config = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $config);
        $context = Context::createDefaultContext();
        $config->set(Module::Contacts->configKey(), true);

        static::assertTrue($gate->isEnabled(Module::Contacts, $this->channelA, $context));
        static::assertSame($this->connectionX, $gate->connectionFor(Module::Contacts, $this->channelA, $context)?->getId());
        static::assertFalse($gate->isEnabled(Module::Contacts, Uuid::randomHex(), $context));

        $config->set(Module::Contacts->configKey(), false, $this->channelA);
        static::assertFalse($gate->isEnabled(Module::Contacts, $this->channelA, $context));
        static::assertTrue($gate->isEnabled(Module::Contacts, $this->channelB, $context));
    }

    private function clientFor(string $salesChannelId): ?\Mvx\ActiveCampaign\Api\ActiveCampaignClient
    {
        $provider = static::getContainer()->get(ConnectionClientProvider::class);
        static::assertInstanceOf(ConnectionClientProvider::class, $provider);

        return $provider->forSalesChannel($salesChannelId, Context::createDefaultContext());
    }
}
