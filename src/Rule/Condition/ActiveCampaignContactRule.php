<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Condition;

use Mvx\ActiveCampaign\Rule\Data\ActiveCampaignContactData;
use Shopware\Core\Checkout\CheckoutRuleScope;
use Shopware\Core\Framework\Rule\Rule;
use Shopware\Core\Framework\Rule\RuleScope;

/**
 * Base of the ActiveCampaign conditions (scope customer). Conditions are pure: they only read the
 * ActiveCampaignContactData extension of the context's customer, which the context factory
 * decorator adds when the sales channel context is created. They have no dependencies and never
 * query the database or ActiveCampaign.
 *
 * Without a customer, or without the extension (module off, no connection), no condition matches.
 * A customer without stored data has an empty extension, so negative conditions match.
 */
abstract class ActiveCampaignContactRule extends Rule
{
    public const PREFIX = 'mvxAc';

    protected function contactData(RuleScope $scope): ?ActiveCampaignContactData
    {
        if (!$scope instanceof CheckoutRuleScope) {
            return null;
        }
        $data = $scope->getSalesChannelContext()->getCustomer()?->getExtension(ActiveCampaignContactData::EXTENSION);

        return $data instanceof ActiveCampaignContactData ? $data : null;
    }
}
