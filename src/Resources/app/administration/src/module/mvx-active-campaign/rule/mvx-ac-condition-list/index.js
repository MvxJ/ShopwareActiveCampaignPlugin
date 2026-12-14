import template from './mvx-ac-condition-list.html.twig';
import remoteCondition from '../remote-condition.mixin';
import '../mvx-ac-condition.scss';

/**
 * "Customer is on ActiveCampaign list": connection, is one of / is none of, lists and status.
 */
Shopware.Component.extend('mvx-ac-condition-list', 'sw-condition-base', {
    template,

    mixins: [remoteCondition],

    computed: {
        operators() {
            return this.conditionDataProviderService.getOperatorSet('multiStore');
        },

        listIds() {
            return this.condition.value?.listIds ?? [];
        },

        status() {
            return this.condition.value?.status ?? 'active';
        },

        listOptions() {
            const options = this.toOptions(this.remoteOptions.lists);
            this.listIds.forEach((id) => {
                if (!options.some((option) => option.value === id)) {
                    options.push({ value: id, label: id });
                }
            });

            return options;
        },

        statusOptions() {
            return ['active', 'unsubscribed'].map((value) => ({
                value,
                label: this.$tc(`mvx-active-campaign.rule.status.${value}`),
            }));
        },
    },

    created() {
        this.ensureValueExist();
        if (!this.condition.value.operator) {
            this.setValue('operator', '=');
        }
        if (!this.condition.value.status) {
            this.setValue('status', 'active');
        }
    },
});
