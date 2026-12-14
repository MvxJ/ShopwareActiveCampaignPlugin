<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Deal;

use Mvx\ActiveCampaign\Crm\Settings\DealStatus;
use Mvx\ActiveCampaign\Crm\Settings\StageRule;
use Mvx\ActiveCampaign\Crm\Settings\StateMachine;

/**
 * Maps the current states of an order to a deal stage and status: the first rule whose machine is
 * in the rule's state wins. No match: null (the deal keeps its stage and status).
 */
final class StageMapper
{
    private function __construct()
    {
    }

    /**
     * @param list<StageRule>       $rules
     * @param array<string, string> $states technical state names keyed by StateMachine value
     */
    public static function map(array $rules, array $states): ?StageRule
    {
        foreach ($rules as $rule) {
            if (($states[$rule->machine->value] ?? null) === $rule->state) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * Rules of a new pipeline "Shopware Orders": completed won, cancelled lost, shipped, paid, open.
     *
     * @param array{new: string, paid: string, shipped: string, completed: string} $stages stage ids
     *
     * @return list<StageRule>
     */
    public static function defaultRules(array $stages): array
    {
        return [
            new StageRule(StateMachine::Order, 'completed', $stages['completed'], DealStatus::Won),
            new StageRule(StateMachine::Order, 'cancelled', null, DealStatus::Lost),
            new StageRule(StateMachine::Delivery, 'shipped', $stages['shipped']),
            new StageRule(StateMachine::Payment, 'paid', $stages['paid']),
            new StageRule(StateMachine::Order, 'open', $stages['new']),
        ];
    }
}
