<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Mapping;

use Mvx\ActiveCampaign\Mapping\MailingList\ListAudience;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingMatcher;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ListMappingMatcher::class)]
#[CoversClass(ListMappingRule::class)]
#[CoversClass(ListAudience::class)]
final class ListMappingMatcherTest extends TestCase
{
    private const CHANNEL = 'c0000000000000000000000000000001';
    private const OTHER_CHANNEL = 'c0000000000000000000000000000002';
    private const LANGUAGE = 'l0000000000000000000000000000001';
    private const GROUP = 'g0000000000000000000000000000001';

    public function testEveryMatchingRuleAppliesWithoutDuplicates(): void
    {
        $rules = [
            new ListMappingRule('1'),
            new ListMappingRule('2', ListAudience::Any, self::CHANNEL),
            new ListMappingRule('3', ListAudience::Any, self::OTHER_CHANNEL),
            new ListMappingRule('4', ListAudience::Any, self::CHANNEL, self::LANGUAGE, self::GROUP),
            new ListMappingRule('2', ListAudience::Any, null, self::LANGUAGE),
        ];

        static::assertSame(['1', '2', '4'], $this->match($rules, ListAudience::Customer, self::LANGUAGE, self::GROUP));
        static::assertSame(['1', '2'], $this->match($rules, ListAudience::Customer, null, null));
    }

    public function testAudienceRestrictsRules(): void
    {
        $rules = [
            new ListMappingRule('news', ListAudience::Newsletter),
            new ListMappingRule('customers', ListAudience::Customer),
            new ListMappingRule('all', ListAudience::Any),
        ];

        static::assertSame(['news', 'all'], $this->match($rules, ListAudience::Newsletter, null, null));
        static::assertSame(['customers', 'all'], $this->match($rules, ListAudience::Customer, null, null));
    }

    public function testDefaultListIsTheFallback(): void
    {
        $rules = [new ListMappingRule('3', ListAudience::Any, self::OTHER_CHANNEL)];

        static::assertSame(['default'], $this->match($rules, ListAudience::Customer, null, null, 'default'));
        static::assertSame([], $this->match($rules, ListAudience::Customer, null, null, null));
        static::assertSame(['9'], $this->match([new ListMappingRule('9')], ListAudience::Customer, null, null, 'default'));
    }

    /**
     * @param list<ListMappingRule> $rules
     *
     * @return list<string>
     */
    private function match(array $rules, ListAudience $audience, ?string $languageId, ?string $groupId, ?string $default = null): array
    {
        return (new ListMappingMatcher())->match($rules, $audience, self::CHANNEL, $languageId, $groupId, $default);
    }
}
