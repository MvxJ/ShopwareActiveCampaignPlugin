<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Contact\Tag;

use Mvx\ActiveCampaign\Contact\Tag\TagPlan;
use Mvx\ActiveCampaign\Contact\Tag\TagPlanner;
use Mvx\ActiveCampaign\Mapping\Tag\TagAction;
use Mvx\ActiveCampaign\Mapping\Tag\TagRuleRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TagPlanner::class)]
#[CoversClass(TagPlan::class)]
final class TagPlannerTest extends TestCase
{
    public function testMatchingAddRulesAddPrefixedTags(): void
    {
        $plan = TagPlanner::plan('shopware:', [], [], [self::rule('r1', 'VIP'), self::rule('r2', 'b2b')], ['r1' => true, 'r2' => false]);

        static::assertSame(['shopware:VIP'], $plan->add);
        static::assertSame([], $plan->keep);
    }

    public function testUnknownResultKeepsTheCurrentState(): void
    {
        $plan = TagPlanner::plan('shopware:', [], [], [self::rule('r1', 'vip'), self::rule('r2', 'old', TagAction::Remove)], ['r1' => null, 'r2' => null]);

        static::assertSame([], $plan->add);
        static::assertSame(['shopware:old', 'shopware:vip'], $plan->keep);
    }

    public function testRemoveRuleWinsOverAddRuleDefaultAndEventTags(): void
    {
        $rules = [self::rule('r1', 'vip'), self::rule('r2', 'vip', TagAction::Remove), self::rule('r3', 'registered', TagAction::Remove)];
        $plan = TagPlanner::plan('sw-', ['newsletter'], ['registered'], $rules, ['r1' => true, 'r2' => true, 'r3' => true]);

        static::assertSame(['newsletter'], $plan->add, 'default tags are not prefixed');
    }

    public function testUnknownRemoveRuleKeepsATagAnAddRuleWants(): void
    {
        $plan = TagPlanner::plan('', [], [], [self::rule('r1', 'vip'), self::rule('r2', 'vip', TagAction::Remove)], ['r1' => true, 'r2' => null]);

        static::assertSame([], $plan->add);
        static::assertSame(['vip'], $plan->keep);
    }

    public function testDefaultAndEventTagsAreUniqueCaseInsensitivelyAndSorted(): void
    {
        $plan = TagPlanner::plan('shopware:', ['Shop', 'shop'], ['registered', 'first-order'], [self::rule('missing', 'x')], []);

        static::assertSame(['Shop', 'shopware:first-order', 'shopware:registered'], $plan->add);
        static::assertSame(['add' => $plan->add, 'keep' => []], TagPlan::fromArray($plan->toArray())->toArray());
    }

    public function testNothingToDoGivesAnEmptyPlan(): void
    {
        static::assertTrue(TagPlanner::plan('shopware:', [], [], [self::rule('r1', 'vip')], ['r1' => false])->isEmpty());
    }

    private static function rule(string $ruleId, string $tag, TagAction $action = TagAction::Add): TagRuleRecord
    {
        return new TagRuleRecord('id-' . $ruleId . $tag, $ruleId, $tag, null, $action, 0);
    }
}
