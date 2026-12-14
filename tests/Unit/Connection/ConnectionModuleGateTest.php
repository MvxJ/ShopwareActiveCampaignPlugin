<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Connection;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Connection part of the gate; the configuration and channel part is covered by
 * TwoChannelIsolationTest.
 */
#[CoversClass(ConnectionModuleGate::class)]
#[CoversClass(ConnectionEntity::class)]
final class ConnectionModuleGateTest extends TestCase
{
    /**
     * @return iterable<string, array{Module, array<string, bool>|null, array<string, string>|null, bool}>
     */
    public static function cases(): iterable
    {
        yield 'contacts default on' => [Module::Contacts, null, null, true];
        yield 'contacts switched off' => [Module::Contacts, ['contacts' => false], null, false];
        yield 'crm default off' => [Module::Crm, null, null, false];
        yield 'crm switched on' => [Module::Crm, ['crm' => true], null, true];
        yield 'deep data on, feature available' => [Module::DeepData, ['deepData' => true], ['deepData' => 'available'], true];
        yield 'deep data on, feature unknown' => [Module::DeepData, ['deepData' => true], null, true];
        yield 'deep data on, feature unavailable' => [Module::DeepData, ['deepData' => true], ['deepData' => 'unavailable'], false];
        yield 'abandoned cart needs deep data' => [Module::AbandonedCart, ['abandonedCart' => true], ['deepData' => 'unavailable'], false];
        yield 'custom objects unavailable' => [Module::CustomObjects, ['customObjects' => true], ['customObjects' => 'unavailable'], false];
        yield 'deep data feature does not limit crm' => [Module::Crm, ['crm' => true], ['deepData' => 'unavailable'], true];
    }

    /**
     * @param array<string, bool>|null $toggles
     * @param array<string, string>|null $features
     */
    #[DataProvider('cases')]
    public function testAllows(Module $module, ?array $toggles, ?array $features, bool $expected): void
    {
        $connection = new ConnectionEntity();
        $connection->assign(['moduleToggles' => $toggles, 'features' => $features]);

        static::assertSame($expected, ConnectionModuleGate::allows($connection, $module));
    }
}
