import template from './mvx-active-campaign-sync-card.html.twig';
import { REMOTE_TYPES } from '../../sync-status';

const POLL_MS = 3000;

/**
 * "Sync" tab of the connection page: resync per remote type and sales channel (optionally forced),
 * progress of the latest runs, retry of the failed records and the link to the sync records.
 */
Shopware.Component.register('mvx-active-campaign-sync-card', {
    template,

    inject: ['mvxActiveCampaignAdminService', 'repositoryFactory', 'acl'],

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
        connectionId: {
            type: String,
            required: true,
        },
    },

    data() {
        return {
            runs: [],
            types: [],
            salesChannelId: null,
            force: false,
            isLoading: false,
            isStarting: false,
            isRetrying: false,
            timer: null,
            remoteTypes: REMOTE_TYPES,
        };
    },

    computed: {
        canEdit() {
            return this.acl.can('activecampaign.editor');
        },

        salesChannelCriteria() {
            const criteria = new Shopware.Data.Criteria(1, 25);
            criteria.addFilter(Shopware.Data.Criteria.equals('activeCampaignConnections.id', this.connectionId));

            return criteria;
        },

        hasActiveRun() {
            return this.runs.some((run) => ['queued', 'running'].includes(run.status));
        },
    },

    created() {
        this.loadRuns();
    },

    beforeUnmount() {
        window.clearTimeout(this.timer);
    },

    methods: {
        loadRuns() {
            this.isLoading = this.runs.length === 0;

            return this.mvxActiveCampaignAdminService
                .getResyncRuns(this.connectionId)
                .then((data) => {
                    this.runs = data.runs || [];
                    window.clearTimeout(this.timer);
                    if (this.hasActiveRun) {
                        this.timer = window.setTimeout(() => this.loadRuns(), POLL_MS);
                    }
                })
                .catch(() => {
                    this.runs = [];
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        toggleType(type, checked) {
            this.types = checked ? [...this.types, type] : this.types.filter((value) => value !== type);
        },

        start() {
            this.isStarting = true;

            return this.mvxActiveCampaignAdminService
                .startResync(this.connectionId, { salesChannelId: this.salesChannelId, types: this.types, force: this.force })
                .then((data) => {
                    this.createNotificationSuccess({
                        message: this.$tc(data.run ? 'mvx-active-campaign.sync.started' : 'mvx-active-campaign.sync.nothingToSync'),
                    });

                    return this.loadRuns();
                })
                .catch(() => this.createNotificationError({ message: this.$tc('mvx-active-campaign.dashboard.actionFailed') }))
                .finally(() => {
                    this.isStarting = false;
                });
        },

        retryFailed() {
            this.isRetrying = true;

            return this.mvxActiveCampaignAdminService
                .retryFailed(this.connectionId)
                .then((result) => this.createNotificationSuccess({
                    message: this.$tc('mvx-active-campaign.dashboard.retried', result.requeued, { count: result.requeued }),
                }))
                .catch(() => this.createNotificationError({ message: this.$tc('mvx-active-campaign.dashboard.actionFailed') }))
                .finally(() => {
                    this.isRetrying = false;
                });
        },

        progress(run) {
            return run.total > 0 ? Math.min(100, Math.round((run.processed / run.total) * 100)) : (run.status === 'done' ? 100 : 0);
        },

        typeList(run) {
            return run.types.map((type) => this.$tc(`mvx-active-campaign.remoteTypes.${type}`)).join(', ');
        },

        formatDate(value) {
            return value ? Shopware.Utils.format.date(value) : '';
        },
    },
});
