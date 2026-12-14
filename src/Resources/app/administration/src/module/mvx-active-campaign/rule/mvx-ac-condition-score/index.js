import template from './mvx-ac-condition-score.html.twig';
import remoteCondition from '../remote-condition.mixin';
import '../mvx-ac-condition.scss';

/**
 * "Customer's ActiveCampaign score": connection, score (accounts can have several), operator and value.
 */
Shopware.Component.extend('mvx-ac-condition-score', 'sw-condition-base', {
    template,

    mixins: [remoteCondition],

    computed: {
        operators() {
            return this.conditionDataProviderService.addEmptyOperatorToOperatorSet(
                this.conditionDataProviderService.getOperatorSet('number'),
            );
        },

        scoreId() {
            return this.condition.value?.scoreId ?? null;
        },

        score() {
            return this.condition.value?.score ?? null;
        },

        scoreOptions() {
            const options = this.toOptions(this.remoteOptions.scores);
            if (this.scoreId && !options.some((option) => option.value === this.scoreId)) {
                options.push({ value: this.scoreId, label: this.scoreId });
            }

            return options;
        },
    },

    created() {
        this.ensureValueExist();
        if (!this.condition.value.operator) {
            this.setValue('operator', '>=');
        }
    },
});
