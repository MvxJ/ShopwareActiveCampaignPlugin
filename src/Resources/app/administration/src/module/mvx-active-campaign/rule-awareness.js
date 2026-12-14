import { AC_CONDITION_TYPES } from './rule/conditions';

/**
 * Rules for tag rules are evaluated per customer without a cart: the rule selection of the tag page
 * (rule-aware-group-key "activeCampaignTagRules") marks rules with cart, line item, promotion or
 * order conditions as not usable, and rules with ActiveCampaign conditions (they would flap; the
 * server rejects them as well).
 */
export const TAG_RULE_ASSIGNMENT = 'activeCampaignTagRules';

const INCOMPATIBLE_PREFIXES = ['cart', 'promotion', 'lineItem', 'order', 'shipping', 'payment', 'allLineItems', 'goods', 'mvxAc'];

export function isIncompatibleCondition(type) {
    return INCOMPATIBLE_PREFIXES.some((prefix) => type.startsWith(prefix));
}

Shopware.Application.addServiceProviderDecorator('ruleConditionDataProviderService', (ruleConditionService) => {
    const grouped = ruleConditionService.getRestrictionsByGroup('cart', 'item', 'promotion', 'flow');
    const types = Object.keys(ruleConditionService.$store || {});

    ruleConditionService.addAwarenessConfiguration(TAG_RULE_ASSIGNMENT, {
        notEquals: [...new Set([...grouped, ...types.filter(isIncompatibleCondition), ...AC_CONDITION_TYPES])],
        snippet: 'mvx-active-campaign.tags.restrictedAssignment',
    });

    return ruleConditionService;
});
