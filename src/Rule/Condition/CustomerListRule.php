<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Condition;

use Shopware\Core\Framework\Rule\RuleConstraints;
use Shopware\Core\Framework\Rule\RuleScope;
use Shopware\Core\Framework\Validation\Constraint\Uuid;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * "Customer is on ActiveCampaign list": lists of one connection with the status active or
 * unsubscribed; = matches when one of the lists has the status, != when none has. List ids
 * belong to the connection; on another connection the condition does not match.
 */
final class CustomerListRule extends ActiveCampaignContactRule
{
    public const RULE_NAME = 'mvxAcCustomerList';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_UNSUBSCRIBED = 'unsubscribed';

    /**
     * @param list<string>|null $listIds
     */
    public function __construct(
        protected string $operator = self::OPERATOR_EQ,
        protected ?string $connectionId = null,
        protected ?array $listIds = null,
        protected string $status = self::STATUS_ACTIVE,
    ) {
        parent::__construct();
    }

    public function match(RuleScope $scope): bool
    {
        $data = $this->contactData($scope);
        if ($data === null || $this->connectionId === null || strtolower($this->connectionId) !== $data->getConnectionId()) {
            return false;
        }

        $on = false;
        foreach ($this->listIds ?? [] as $listId) {
            if ($data->listStatus((string) $listId) === $this->status) {
                $on = true;

                break;
            }
        }

        return $this->operator === self::OPERATOR_NEQ ? !$on : $on;
    }

    public function getConstraints(): array
    {
        return [
            'operator' => RuleConstraints::stringOperators(false),
            'connectionId' => [new NotBlank(), new Uuid()],
            'listIds' => RuleConstraints::stringArray(),
            'status' => RuleConstraints::choice([self::STATUS_ACTIVE, self::STATUS_UNSUBSCRIBED]),
        ];
    }
}
