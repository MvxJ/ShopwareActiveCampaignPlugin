<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Rule;

use Mvx\ActiveCampaign\Contact\Tag\Rule\CustomerRuleEvaluator;
use Mvx\ActiveCampaign\Contact\Tag\Rule\RuleConditionInspector;
use Mvx\ActiveCampaign\Rule\Condition\ActiveCampaignContactRule;
use Mvx\ActiveCampaign\Rule\Condition\CustomerBouncedRule;
use Mvx\ActiveCampaign\Rule\Condition\CustomerLeadScoreRule;
use Mvx\ActiveCampaign\Rule\Condition\CustomerListRule;
use Mvx\ActiveCampaign\Rule\Condition\CustomerTagRule;
use Mvx\ActiveCampaign\Rule\Data\ActiveCampaignContactData;
use Mvx\ActiveCampaign\Rule\Data\RemoteContactDataLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\CheckoutRuleScope;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Framework\Rule\Container\AndRule;
use Shopware\Core\Framework\Rule\Container\OrRule;
use Shopware\Core\Framework\Rule\Rule;
use Shopware\Core\Framework\Rule\RuleScope;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

#[CoversClass(ActiveCampaignContactRule::class)]
#[CoversClass(CustomerTagRule::class)]
#[CoversClass(CustomerListRule::class)]
#[CoversClass(CustomerBouncedRule::class)]
#[CoversClass(CustomerLeadScoreRule::class)]
#[CoversClass(ActiveCampaignContactData::class)]
#[CoversClass(RemoteContactDataLoader::class)]
final class ConditionsTest extends TestCase
{
    private const CONNECTION = '0190d2b0c4a97c5a9f1b6d0a3e2f4c11';

    public function testTagCondition(): void
    {
        $data = new ActiveCampaignContactData(self::CONNECTION, ['VIP', 'gold']);

        static::assertTrue($this->evaluate(new CustomerTagRule('=', ['vip']), $data), 'case-insensitive');
        static::assertFalse($this->evaluate(new CustomerTagRule('=', ['silver']), $data));
        static::assertTrue($this->evaluate(new CustomerTagRule('!=', ['silver']), $data));
        static::assertFalse($this->evaluate(new CustomerTagRule('!=', [' Gold ']), $data));
        static::assertFalse($this->evaluate(new CustomerTagRule('empty'), $data));
        static::assertTrue($this->evaluate(new CustomerTagRule('empty'), ActiveCampaignContactData::empty(self::CONNECTION)));
        static::assertTrue($this->evaluate(new CustomerTagRule('!=', ['vip']), ActiveCampaignContactData::empty(self::CONNECTION)), 'no stored data: negative conditions match');
    }

    public function testListCondition(): void
    {
        $data = new ActiveCampaignContactData(self::CONNECTION, [], ['7' => 'active', '9' => 'unsubscribed']);

        static::assertTrue($this->evaluate(new CustomerListRule('=', self::CONNECTION, ['3', '7'], 'active'), $data));
        static::assertTrue($this->evaluate(new CustomerListRule('=', strtoupper(self::CONNECTION), ['9'], 'unsubscribed'), $data));
        static::assertFalse($this->evaluate(new CustomerListRule('=', self::CONNECTION, ['9'], 'active'), $data));
        static::assertTrue($this->evaluate(new CustomerListRule('!=', self::CONNECTION, ['9'], 'active'), $data));
        static::assertFalse($this->evaluate(new CustomerListRule('=', 'ffffffffffffffffffffffffffffffff', ['7'], 'active'), $data), 'other connection');
        static::assertFalse($this->evaluate(new CustomerListRule('!=', 'ffffffffffffffffffffffffffffffff', ['7'], 'active'), $data), 'other connection, negative');
    }

    public function testBouncedCondition(): void
    {
        $hard = new ActiveCampaignContactData(self::CONNECTION, [], [], 'hard');
        $none = ActiveCampaignContactData::empty(self::CONNECTION);

        static::assertTrue($this->evaluate(new CustomerBouncedRule(true, 'any'), $hard));
        static::assertTrue($this->evaluate(new CustomerBouncedRule(true, 'hard'), $hard));
        static::assertFalse($this->evaluate(new CustomerBouncedRule(true, 'soft'), $hard));
        static::assertTrue($this->evaluate(new CustomerBouncedRule(false, 'soft'), $hard));
        static::assertFalse($this->evaluate(new CustomerBouncedRule(true, 'any'), $none));
        static::assertTrue($this->evaluate(new CustomerBouncedRule(false, 'any'), $none));
    }

    public function testLeadScoreCondition(): void
    {
        $data = new ActiveCampaignContactData(self::CONNECTION, [], [], null, ['3' => 50.0]);

        static::assertTrue($this->evaluate(new CustomerLeadScoreRule('>=', self::CONNECTION, '3', 50), $data));
        static::assertFalse($this->evaluate(new CustomerLeadScoreRule('>', self::CONNECTION, '3', 50), $data));
        static::assertTrue($this->evaluate(new CustomerLeadScoreRule('<', self::CONNECTION, '3', 50.5), $data));
        static::assertFalse($this->evaluate(new CustomerLeadScoreRule('>=', self::CONNECTION, '4', 0), $data), 'missing value');
        static::assertTrue($this->evaluate(new CustomerLeadScoreRule('empty', self::CONNECTION, '4'), $data));
        static::assertTrue($this->evaluate(new CustomerLeadScoreRule('!=', self::CONNECTION, '4', 1), $data));
        static::assertFalse($this->evaluate(new CustomerLeadScoreRule('>=', 'ffffffffffffffffffffffffffffffff', '3', 0), $data), 'other connection');
    }

    public function testNothingMatchesWithoutCustomerOrData(): void
    {
        $rules = [new CustomerTagRule('!=', ['vip']), new CustomerListRule('!=', self::CONNECTION, ['7']), new CustomerBouncedRule(false), new CustomerLeadScoreRule('empty', self::CONNECTION, '3')];
        foreach ($rules as $rule) {
            static::assertFalse($rule->match($this->scope(null)), $rule->getName() . ' without customer');
            static::assertFalse($rule->match($this->scope(new CustomerEntity())), $rule->getName() . ' without the extension (module off)');
            static::assertFalse($rule->match($this->createStub(RuleScope::class)), $rule->getName() . ' outside of a checkout scope');
        }
    }

    public function testConditionsHaveNoDependenciesAndValidConstraints(): void
    {
        foreach ([CustomerTagRule::class, CustomerListRule::class, CustomerBouncedRule::class, CustomerLeadScoreRule::class] as $class) {
            $constructor = (new \ReflectionClass($class))->getConstructor();
            static::assertNotNull($constructor);
            foreach ($constructor->getParameters() as $parameter) {
                static::assertTrue($parameter->isDefaultValueAvailable(), $class . ': only scalar values with defaults, no services');
                $type = $parameter->getType();
                static::assertTrue($type instanceof \ReflectionNamedType && $type->isBuiltin(), $class . '::$' . $parameter->getName());
            }
            $rule = new $class();
            static::assertStringStartsWith(ActiveCampaignContactRule::PREFIX, $rule->getName());
            static::assertNotEmpty($rule->getConstraints());
        }
        static::assertArrayNotHasKey('tagNames', (new CustomerTagRule('empty'))->getConstraints());
        static::assertArrayNotHasKey('score', (new CustomerLeadScoreRule('empty'))->getConstraints());
        $operatorSet = (new CustomerTagRule())->getConfig()->getData()['operatorSet'] ?? null;
        static::assertIsArray($operatorSet);
        static::assertSame(['=', '!=', 'empty'], $operatorSet['operators'] ?? null);
    }

    public function testTagRulesTreatActiveCampaignConditionsAsUnusable(): void
    {
        static::assertSame(['mvxAcCustomerTag'], RuleConditionInspector::incompatible(['customerLoggedIn', 'mvxAcCustomerTag']));
        static::assertTrue(CustomerRuleEvaluator::hasActiveCampaignCondition(new AndRule([new OrRule([new CustomerBouncedRule()])])));
        static::assertFalse(CustomerRuleEvaluator::hasActiveCampaignCondition(new AndRule([new OrRule([])])));
    }

    public function testDataFromRow(): void
    {
        $data = RemoteContactDataLoader::fromRow(self::CONNECTION, [
            'tags' => '["VIP"]',
            'list_statuses' => '{"7": {"status": "active", "at": null, "source": "pull"}, "8": "broken"}',
            'bounce_type' => '',
            'scores' => '{"3": "12.5", "4": "x"}',
            'refreshed_at' => '2026-12-14 10:00:00.000',
        ]);

        static::assertTrue($data->hasTag('vip'));
        static::assertSame(['7' => 'active'], $data->getListStatuses());
        static::assertNull($data->getBounceType());
        static::assertSame(['3' => 12.5], $data->getScores());
        static::assertSame('2026-12-14T10:00:00+00:00', $data->getRefreshedAt()?->format(\DATE_ATOM));
    }

    private function evaluate(Rule $rule, ActiveCampaignContactData $data): bool
    {
        $customer = new CustomerEntity();
        $customer->addExtension(ActiveCampaignContactData::EXTENSION, $data);

        return $rule->match($this->scope($customer));
    }

    private function scope(?CustomerEntity $customer): CheckoutRuleScope
    {
        $context = $this->createStub(SalesChannelContext::class);
        $context->method('getCustomer')->willReturn($customer);

        return new CheckoutRuleScope($context);
    }
}
