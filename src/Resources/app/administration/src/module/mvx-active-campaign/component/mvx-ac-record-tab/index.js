import template from './mvx-ac-record-tab.html.twig';
import { isGivenUp } from '../../sync-status';

/**
 * "ActiveCampaign" tab of the customer and order detail pages. Customers show the live contact data
 * (tags, lists, automations, lead score, activities, link to ActiveCampaign); orders show the stored
 * e-commerce order and deal state. Both offer "sync now".
 */
Shopware.Component.register('mvx-ac-record-tab', {
    template,

    inject: ['mvxActiveCampaignAdminService', 'acl'],

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
        entity: {
            type: String,
            required: true,
            validator: (value) => ['customer', 'order'].includes(value),
        },
    },

    data() {
        return {
            data: null,
            isLoading: true,
            isSyncing: false,
        };
    },

    computed: {
        recordId() {
            return this.$route.params.id;
        },

        canSync() {
            return this.acl.can('activecampaign.editor');
        },

        contact() {
            return this.data ? this.data.contact : null;
        },

        acLink() {
            if (this.entity === 'customer') {
                return this.contact ? this.contact.url : null;
            }

            return this.data && this.data.links ? this.data.links.deal || this.data.links.contact : null;
        },
    },

    created() {
        this.load();
    },

    methods: {
        load() {
            this.isLoading = true;
            const call = this.entity === 'customer'
                ? this.mvxActiveCampaignAdminService.getCustomer(this.recordId)
                : this.mvxActiveCampaignAdminService.getOrder(this.recordId);

            return call
                .then((data) => {
                    this.data = data;
                })
                .catch(() => {
                    this.data = { connection: null, states: [], error: 'load_failed' };
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        syncNow() {
            this.isSyncing = true;
            const call = this.entity === 'customer'
                ? this.mvxActiveCampaignAdminService.syncCustomer(this.recordId)
                : this.mvxActiveCampaignAdminService.syncOrder(this.recordId);

            return call
                .then((result) => {
                    this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.record.syncQueued', result.queued, { count: result.queued }) });

                    return this.load();
                })
                .catch(() => this.createNotificationError({ message: this.$tc('mvx-active-campaign.record.syncFailed') }))
                .finally(() => {
                    this.isSyncing = false;
                });
        },

        isGivenUp(state) {
            return isGivenUp(state);
        },

        formatDate(value) {
            if (!value) {
                return '–';
            }

            return Shopware.Utils.format.date(String(value).replace(' ', 'T'));
        },
    },
});
