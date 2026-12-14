import template from './mvx-active-campaign-sync-records.html.twig';
import { isGivenUp, recordRoute, REMOTE_TYPES, STATUSES } from '../../sync-status';
import { syncRecordFilters } from '../../sync-filters';

const { Criteria } = Shopware.Data;

/**
 * Sync records (activecampaign_sync_state) with filters, retry and resend of selected rows and a
 * detail modal with the error and the payload as it would be built now.
 */
Shopware.Component.register('mvx-active-campaign-sync-records', {
    template,

    inject: ['repositoryFactory', 'mvxActiveCampaignAdminService', 'acl'],

    mixins: [Shopware.Mixin.getByName('notification')],

    data() {
        const query = this.$route?.query || {};

        return {
            items: null,
            total: 0,
            page: 1,
            limit: 25,
            isLoading: false,
            selection: {},
            busy: null,
            detailId: null,
            filter: {
                connectionId: query.connectionId || null,
                remoteType: query.remoteType || null,
                entityName: null,
                status: query.status || null,
                givenUp: false,
                errorCode: '',
                from: null,
                to: null,
            },
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('activecampaign_sync_state');
        },

        canEdit() {
            return this.acl.can('activecampaign.editor');
        },

        selectedIds() {
            return Object.keys(this.selection);
        },

        columns() {
            return [
                { property: 'entityName', label: this.$tc('mvx-active-campaign.records.record'), allowResize: true, sortable: false },
                { property: 'remoteType', label: this.$tc('mvx-active-campaign.dashboard.type'), allowResize: true },
                { property: 'status', label: this.$tc('mvx-active-campaign.sync.status'), allowResize: true },
                { property: 'attempts', label: this.$tc('mvx-active-campaign.records.attempts'), allowResize: true },
                { property: 'lastErrorCode', label: this.$tc('mvx-active-campaign.records.error'), allowResize: true },
                { property: 'connection.name', label: this.$tc('mvx-active-campaign.records.connection'), allowResize: true, sortable: false },
                { property: 'updatedAt', label: this.$tc('mvx-active-campaign.records.updatedAt'), allowResize: true },
            ];
        },

        remoteTypeOptions() {
            return REMOTE_TYPES.map((value) => ({ value, label: this.$tc(`mvx-active-campaign.remoteTypes.${value}`) }));
        },

        statusOptions() {
            return STATUSES.map((value) => ({ value, label: this.$tc(`mvx-active-campaign.status.${value}`) }));
        },

        entityOptions() {
            return ['customer', 'newsletter_recipient', 'order', 'product', 'customer_wishlist_product', 'product_review'].map((value) => ({ value, label: this.$tc(`mvx-active-campaign.records.entities.${value}`) }));
        },
    },

    created() {
        this.load();
    },

    methods: {
        criteria() {
            const criteria = new Criteria(this.page, this.limit);
            syncRecordFilters(this.filter).forEach((filter) => criteria.addFilter(filter));
            criteria.addAssociation('connection');
            ['customer', 'order', 'product', 'newsletterRecipient'].forEach((association) => criteria.addAssociation(association));
            criteria.addSorting(Criteria.sort('updatedAt', 'DESC'));
            criteria.setTotalCountMode(1);

            return criteria;
        },

        load() {
            this.isLoading = true;

            return this.repository
                .search(this.criteria())
                .then((result) => {
                    this.items = result;
                    this.total = result.total;
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        applyFilter() {
            this.page = 1;

            return this.load();
        },

        resetFilter() {
            Object.assign(this.filter, { connectionId: null, remoteType: null, entityName: null, status: null, givenUp: false, errorCode: '', from: null, to: null });

            return this.applyFilter();
        },

        onPageChange({ page, limit }) {
            this.page = page;
            this.limit = limit;

            return this.load();
        },

        onSelectionChange(selection) {
            this.selection = selection;
        },

        run(action, ids) {
            this.busy = action;
            const call = action === 'retry'
                ? this.mvxActiveCampaignAdminService.retrySyncStates(ids)
                : this.mvxActiveCampaignAdminService.resetSyncStates(ids);

            return call
                .then((result) => {
                    const count = action === 'retry' ? result.requeued : result.queued;
                    this.createNotificationSuccess({ message: this.$tc(`mvx-active-campaign.records.${action}Done`, count, { count }) });

                    return this.load();
                })
                .catch(() => this.createNotificationError({ message: this.$tc('mvx-active-campaign.dashboard.actionFailed') }))
                .finally(() => {
                    this.busy = null;
                });
        },

        recordLabel(item) {
            const record = item.customer || item.order || item.product || item.newsletterRecipient;
            if (!record) {
                return item.entityId;
            }

            return record.email || record.orderNumber || record.productNumber || item.entityId;
        },

        recordRoute(item) {
            return recordRoute(item.entityName, item.entityId);
        },

        isGivenUp(item) {
            return isGivenUp(item);
        },

        formatDate(value) {
            return value ? Shopware.Utils.format.date(value) : '';
        },
    },
});
