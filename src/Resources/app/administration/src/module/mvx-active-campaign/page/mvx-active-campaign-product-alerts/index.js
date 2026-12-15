import template from './mvx-active-campaign-product-alerts.html.twig';
import './mvx-active-campaign-product-alerts.scss';
import { STATUSES, TYPES, statusVariant } from '../../product-alerts';

/**
 * Product alerts of a connection: the most wanted products and the alerts with filters (type,
 * status, product, sales channel); an open alert can be cancelled.
 */
Shopware.Component.register('mvx-active-campaign-product-alerts', {
    template,

    inject: ['acl', 'mvxActiveCampaignProductAlertService'],

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
        connectionId: {
            type: String,
            required: true,
        },
    },

    data() {
        return {
            alerts: [],
            total: 0,
            page: 1,
            limit: 25,
            topProducts: [],
            filter: { type: null, status: null, productId: null, salesChannelId: null },
            isLoading: false,
            isWorking: false,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    computed: {
        canEdit() {
            return this.acl.can('activecampaign.editor');
        },

        typeOptions() {
            return TYPES.map((value) => ({ value, label: this.$tc(`mvx-active-campaign.productAlerts.type.${value}`) }));
        },

        statusOptions() {
            return STATUSES.map((value) => ({ value, label: this.$tc(`mvx-active-campaign.productAlerts.status.${value}`) }));
        },

        pages() {
            return Math.max(1, Math.ceil(this.total / this.limit));
        },
    },

    watch: {
        connectionId() {
            this.load();
        },
    },

    created() {
        this.load();
    },

    methods: {
        statusVariant,

        load() {
            this.isLoading = true;
            const params = { page: this.page, limit: this.limit };
            Object.keys(this.filter).forEach((key) => {
                if (this.filter[key]) {
                    params[key] = this.filter[key];
                }
            });

            return Promise.all([
                this.mvxActiveCampaignProductAlertService.alerts(this.connectionId, params),
                this.mvxActiveCampaignProductAlertService.status(this.connectionId),
            ])
                .then(([list, status]) => {
                    this.alerts = list.alerts || [];
                    this.total = list.total || 0;
                    this.topProducts = status.topProducts || [];
                })
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isLoading = false;
                });
        },

        onFilter(key, value) {
            this.filter = { ...this.filter, [key]: value || null };
            this.page = 1;

            return this.load();
        },

        onPage(page) {
            this.page = Math.min(Math.max(1, page), this.pages);

            return this.load();
        },

        onCancel(alert) {
            this.isWorking = true;

            return this.mvxActiveCampaignProductAlertService.cancel(this.connectionId, alert.id)
                .then(() => {
                    this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.productAlerts.cancelled') });

                    return this.load();
                })
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isWorking = false;
                });
        },

        isOpen(alert) {
            return ['pending', 'active'].includes(alert.status);
        },

        date(value) {
            return value ? Shopware.Utils.format.date(value) : '-';
        },

        notifyError(error) {
            const errors = error?.response?.data?.errors || [];
            this.createNotificationError({
                message: errors.map((item) => item.detail).filter(Boolean).join(' ') || this.$tc('mvx-active-campaign.productAlerts.actionFailed'),
            });
        },
    },
});
