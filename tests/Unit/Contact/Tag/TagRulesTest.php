<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Contact\Tag;

use Mvx\ActiveCampaign\Config\EventTag;
use Mvx\ActiveCampaign\Config\TagName;
use Mvx\ActiveCampaign\Contact\Tag\Rule\RuleConditionInspector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RuleConditionInspector::class)]
#[CoversClass(EventTag::class)]
#[CoversClass(TagName::class)]
final class TagRulesTest extends TestCase
{
    public function testCartConditionsAreIncompatibleAndTimeConditionsAreRecognised(): void
    {
        $types = ['andContainer', 'cartCartAmount', 'customerCustomerGroup', 'customerDaysSinceLastOrder', 'promotionCode', 'cartLineItem', 'orderTag', 'paymentMethod'];

        static::assertSame(['cartCartAmount', 'promotionCode', 'cartLineItem', 'orderTag', 'paymentMethod'], RuleConditionInspector::incompatible($types));
        static::assertTrue(RuleConditionInspector::isTimeBased($types));
        static::assertFalse(RuleConditionInspector::isTimeBased(['customerCustomerGroup', 'customerOrderCount']));
    }

    public function testEventTagOptions(): void
    {
        $options = ['registered' => ['enabled' => false, 'name' => 'signup'], 'newsletter' => ['name' => ' ']];

        static::assertFalse(EventTag::Registered->isEnabledIn($options));
        static::assertSame('signup', EventTag::Registered->nameIn($options));
        static::assertTrue(EventTag::Newsletter->isEnabledIn($options));
        static::assertSame('newsletter', EventTag::Newsletter->nameIn($options));
        static::assertSame('first-order', EventTag::FirstOrder->nameIn([]));
    }

    public function testTagNames(): void
    {
        static::assertNull(TagName::error('vip'));
        static::assertNotNull(TagName::error(''));
        static::assertNotNull(TagName::error(' vip'));
        static::assertNotNull(TagName::error('a,b'));
        static::assertNotNull(TagName::error(str_repeat('x', 201)));
        static::assertNotNull(TagName::error(5));
    }
}
