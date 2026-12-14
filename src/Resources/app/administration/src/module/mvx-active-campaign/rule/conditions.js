/**
 * ActiveCampaign Rule Builder conditions (scope checkout, own group). The data comes from webhooks,
 * the hourly pull and the login refresh, never from a live request during the evaluation.
 */
export const AC_CONDITION_GROUP = 'mvxActiveCampaign';

export const AC_CONDITIONS = {
    mvxAcCustomerTag: 'sw-condition-generic',
    mvxAcCustomerList: 'mvx-ac-condition-list',
    mvxAcCustomerBounced: 'sw-condition-generic',
    mvxAcCustomerLeadScore: 'mvx-ac-condition-score',
};

export const AC_CONDITION_TYPES = Object.keys(AC_CONDITIONS);

export function registerConditions(ruleConditionService) {
    ruleConditionService.upsertGroup(AC_CONDITION_GROUP, {
        id: AC_CONDITION_GROUP,
        name: 'mvx-active-campaign.rule.group',
    });

    Object.entries(AC_CONDITIONS).forEach(([type, component]) => {
        ruleConditionService.addCondition(type, {
            component,
            label: `mvx-active-campaign.rule.conditions.${type}`,
            scopes: ['checkout'],
            group: AC_CONDITION_GROUP,
        });
    });

    return ruleConditionService;
}
