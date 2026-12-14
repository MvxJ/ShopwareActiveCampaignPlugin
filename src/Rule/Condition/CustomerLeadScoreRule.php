<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Condition;

use Shopware\Core\Framework\Rule\RuleComparison;
use Shopware\Core\Framework\Rule\RuleConstraints;
use Shopware\Core\Framework\Rule\RuleScope;
use Shopware\Core\Framework\Validation\Constraint\Uuid;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * "Customer's ActiveCampaign score": one score of a connection (accounts can have several) compared
 * with a number. Score values come from the login refresh; a missing value matches != and empty
 * only. On another connection the condition does not match.
 */
final class CustomerLeadScoreRule extends ActiveCampaignContactRule
{
    public const RULE_NAME = 'mvxAcCustomerLeadScore';

    public function __construct(
        protected string $operator = self::OPERATOR_GTE,
        protected ?string $connectionId = null,
        protected ?string $scoreId = null,
        protected ?float $score = null,
    ) {
        parent::__construct();
    }

    public function match(RuleScope $scope): bool
    {
        $data = $this->contactData($scope);
        if ($data === null || $this->connectionId === null || $this->scoreId === null || strtolower($this->connectionId) !== $data->getConnectionId()) {
            return false;
        }

        return RuleComparison::numeric($data->score($this->scoreId), $this->score, $this->operator);
    }

    public function getConstraints(): array
    {
        $constraints = [
            'operator' => RuleConstraints::numericOperators(),
            'connectionId' => [new NotBlank(), new Uuid()],
            'scoreId' => RuleConstraints::string(),
        ];
        if ($this->operator !== self::OPERATOR_EMPTY) {
            $constraints['score'] = RuleConstraints::float();
        }

        return $constraints;
    }
}
