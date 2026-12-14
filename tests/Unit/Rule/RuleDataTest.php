<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Rule;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Rule\Data\RuleUsageFlag;
use Mvx\ActiveCampaign\Rule\Refresh\ConditionReferenceCollector;
use Mvx\ActiveCampaign\Rule\Refresh\RefreshContactDataMessage;
use Mvx\ActiveCampaign\Rule\Refresh\RuleDataPullMessage;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(RuleUsageFlag::class)]
#[CoversClass(ConditionReferenceCollector::class)]
final class RuleDataTest extends TestCase
{
    private const CONNECTION = '0190d2b0c4a97c5a9f1b6d0a3e2f4c11';

    public function testUsageFlagIsCachedAndInvalidatedOnConditionWrites(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(static::exactly(2))->method('fetchOne')->willReturnOnConsecutiveCalls(false, 1);
        $cache = new ArrayAdapter();

        $flag = new RuleUsageFlag($connection, $cache);
        static::assertFalse($flag->anyRuleUsesAcConditions());
        $flag->reset();
        static::assertFalse((new RuleUsageFlag($connection, $cache))->anyRuleUsesAcConditions(), 'served from the cache');

        static::assertArrayHasKey('rule_condition.written', RuleUsageFlag::getSubscribedEvents());
        $flag->invalidate();
        static::assertTrue($flag->anyRuleUsesAcConditions());
    }

    public function testReferencesOfConditions(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([
            ['type' => 'mvxAcCustomerTag', 'value' => '{"operator": "=", "tagNames": ["VIP", " vip ", "gold", ""]}'],
            ['type' => 'mvxAcCustomerTag', 'value' => '{"operator": "empty"}'],
            ['type' => 'mvxAcCustomerList', 'value' => '{"operator": "=", "connectionId": "' . strtoupper(self::CONNECTION) . '", "listIds": ["7", 8, "x"]}'],
            ['type' => 'mvxAcCustomerList', 'value' => '{"operator": "=", "connectionId": "ffffffffffffffffffffffffffffffff", "listIds": ["9"]}'],
            ['type' => 'mvxAcCustomerList', 'value' => 'broken'],
        ]);

        static::assertSame(['tags' => ['VIP', 'gold'], 'lists' => ['7', '8']], (new ConditionReferenceCollector($connection))->collect(self::CONNECTION));
    }

    public function testRuleDataMessagesUseTheBulkLane(): void
    {
        static::assertSame(Lane::Bulk, SyncDispatcher::lane(new RuleDataPullMessage(self::CONNECTION)));
        static::assertSame(Lane::Bulk, SyncDispatcher::lane(new RefreshContactDataMessage(self::CONNECTION, self::CONNECTION)));
        static::assertSame(2, (new RefreshContactDataMessage(self::CONNECTION, 'c'))->withAttempt(2)->attempt);
    }
}
