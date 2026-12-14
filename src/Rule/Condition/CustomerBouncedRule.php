<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Condition;

use Shopware\Core\Framework\Rule\RuleConfig;
use Shopware\Core\Framework\Rule\RuleConstraints;
use Shopware\Core\Framework\Rule\RuleScope;

/**
 * "Customer's e-mail address bounced in ActiveCampaign": yes / no, optionally only hard or soft
 * bounces (the last bounce reported by webhooks).
 */
final class CustomerBouncedRule extends ActiveCampaignContactRule
{
    public const RULE_NAME = 'mvxAcCustomerBounced';
    public const TYPES = ['any', 'hard', 'soft'];

    public function __construct(
        protected bool $isBounced = true,
        protected string $bounceType = 'any',
    ) {
        parent::__construct();
    }

    public function match(RuleScope $scope): bool
    {
        $data = $this->contactData($scope);
        if ($data === null) {
            return false;
        }
        $type = $data->getBounceType();
        $bounced = $type !== null && ($this->bounceType === 'any' || $this->bounceType === $type);

        return $this->isBounced === $bounced;
    }

    public function getConstraints(): array
    {
        return [
            'isBounced' => RuleConstraints::bool(true),
            'bounceType' => RuleConstraints::choice(self::TYPES),
        ];
    }

    public function getConfig(): RuleConfig
    {
        return (new RuleConfig())
            ->booleanField('isBounced')
            ->selectField('bounceType', self::TYPES);
    }
}
