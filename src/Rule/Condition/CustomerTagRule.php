<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Condition;

use Shopware\Core\Framework\Rule\RuleConfig;
use Shopware\Core\Framework\Rule\RuleConstraints;
use Shopware\Core\Framework\Rule\RuleScope;

/**
 * "Customer has ActiveCampaign tag": tag names (case-insensitive, valid for every connection), is
 * one of / is none of / has no tags.
 */
final class CustomerTagRule extends ActiveCampaignContactRule
{
    public const RULE_NAME = 'mvxAcCustomerTag';

    /**
     * @param list<string>|null $tagNames
     */
    public function __construct(
        protected string $operator = self::OPERATOR_EQ,
        protected ?array $tagNames = null,
    ) {
        parent::__construct();
    }

    public function match(RuleScope $scope): bool
    {
        $data = $this->contactData($scope);
        if ($data === null) {
            return false;
        }
        if ($this->operator === self::OPERATOR_EMPTY) {
            return !$data->hasTags();
        }

        $has = false;
        foreach ($this->tagNames ?? [] as $name) {
            if (\is_string($name) && $data->hasTag($name)) {
                $has = true;

                break;
            }
        }

        return $this->operator === self::OPERATOR_NEQ ? !$has : $has;
    }

    public function getConstraints(): array
    {
        $constraints = ['operator' => RuleConstraints::stringOperators()];
        if ($this->operator !== self::OPERATOR_EMPTY) {
            $constraints['tagNames'] = RuleConstraints::stringArray();
        }

        return $constraints;
    }

    public function getConfig(): RuleConfig
    {
        return (new RuleConfig())
            ->operatorSet(RuleConfig::OPERATOR_SET_STRING, true, true)
            ->taggedField('tagNames');
    }
}
