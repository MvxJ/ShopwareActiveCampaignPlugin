import template from './mvx-active-campaign-field-preview-modal.html.twig';

const { Criteria } = Shopware.Data;

/**
 * Shows the contact payload of a customer exactly as the sync sends it (saved mappings).
 */
Shopware.Component.register('mvx-active-campaign-field-preview-modal', {
    template,

    inject: ['mvxActiveCampaignFieldMappingService'],

    mixins: [Shopware.Mixin.getByName('notification')],

    emits: ['close'],

    props: {
        connection: {
            type: Object,
            required: true,
        },
    },

    data() {
        return {
            customerId: null,
            result: null,
            isLoading: false,
        };
    },

    computed: {
        customerCriteria() {
            const criteria = new Criteria(1, 25);
            const channelIds = this.connection?.salesChannels?.getIds?.() || [];
            if (channelIds.length > 0) {
                criteria.addFilter(Criteria.equalsAny('salesChannelId', channelIds));
            }

            return criteria;
        },

        requestJson() {
            return this.result?.request ? JSON.stringify({ ...this.result.request, lists: this.result.lists }, null, 2) : '';
        },
    },

    methods: {
        onCustomer(customerId) {
            this.customerId = customerId;
            this.result = null;
            if (!customerId) {
                return Promise.resolve();
            }
            this.isLoading = true;

            return this.mvxActiveCampaignFieldMappingService
                .preview(this.connection.id, { customerId })
                .then((result) => {
                    this.result = result;
                })
                .catch(() => {
                    this.createNotificationError({ message: this.$tc('mvx-active-campaign.fieldMapping.actionFailed') });
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        warningText(warning) {
            return this.$tc(`mvx-active-campaign.fieldMapping.warning.${warning.code}`, 0, warning);
        },
    },
});
