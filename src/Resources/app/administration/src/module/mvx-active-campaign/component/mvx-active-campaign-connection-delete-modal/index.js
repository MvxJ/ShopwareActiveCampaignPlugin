import template from './mvx-active-campaign-connection-delete-modal.html.twig';

Shopware.Component.register('mvx-active-campaign-connection-delete-modal', {
    template,

    inject: ['mvxActiveCampaignConnectionService'],

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
        connection: {
            type: Object,
            required: true,
        },
    },

    emits: ['close', 'deleted'],

    data() {
        return {
            removeRemoteData: true,
            isLoading: false,
            failedSteps: [],
        };
    },

    methods: {
        onDelete(force = false) {
            this.isLoading = true;

            return this.mvxActiveCampaignConnectionService
                .remove(this.connection.id, { removeRemoteData: this.removeRemoteData, force })
                .then(() => {
                    this.createNotificationSuccess({
                        message: this.$tc('mvx-active-campaign.connection.delete.success', 0, { name: this.connection.name }),
                    });
                    this.$emit('deleted');
                })
                .catch((error) => {
                    const apiError = error?.response?.data?.errors?.[0];
                    if (apiError?.code === 'MVX_ACTIVE_CAMPAIGN__REMOTE_CLEANUP_FAILED') {
                        this.failedSteps = (apiError.meta?.parameters?.steps || []).filter((step) => step.status === 'failed');

                        return;
                    }

                    this.createNotificationError({ message: apiError?.detail || this.$tc('mvx-active-campaign.connection.error.generic') });
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        stepLabel(step) {
            const key = `mvx-active-campaign.connection.delete.step.${step.step}`;
            const label = this.$tc(key);

            return label === key ? step.step : label;
        },
    },
});
