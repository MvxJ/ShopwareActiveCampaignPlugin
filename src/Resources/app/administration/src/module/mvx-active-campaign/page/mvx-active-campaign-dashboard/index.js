import template from './mvx-active-campaign-dashboard.html.twig';
import './mvx-active-campaign-dashboard.scss';
import { REMOTE_TYPES, totals } from '../../sync-status';

const REFRESH_MS = 30000;

/**
 * Start page of Marketing > ActiveCampaign: status and sync statistics per connection, queue depth,
 * recent errors, rate limit usage and quick actions. Refreshes every 30 seconds while visible.
 */
Shopware.Component.register('mvx-active-campaign-dashboard', {
    template,

    inject: ['mvxActiveCampaignAdminService', 'acl'],

    mixins: [Shopware.Mixin.getByName('notification')],

    data() {
        return {
            isLoading: true,
            loadFailed: false,
            connections: [],
            queues: {},
            busy: null,
            timer: null,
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

        canCreate() {
            return this.acl.can('activecampaign.creator');
        },
    },

    created() {
        this.load();
        this.timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                this.load(true);
            }
        }, REFRESH_MS);
    },

    beforeUnmount() {
        window.clearInterval(this.timer);
    },

    methods: {
        load(silent = false) {
            if (!silent) {
                this.isLoading = true;
            }
            this.loadFailed = false;

            return this.mvxActiveCampaignAdminService
                .getDashboard()
                .then((data) => {
                    this.connections = data.connections || [];
                    this.queues = data.queues || {};
                })
                .catch(() => {
                    this.loadFailed = true;
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        totals(connection) {
            return totals(connection.types);
        },

        typeRows(connection) {
            return REMOTE_TYPES.filter((type) => connection.types && connection.types[type]).map((type) => ({ type, ...connection.types[type] }));
        },

        hasPrompts(connection) {
            return Object.values(connection.prompts || {}).some((value) => value);
        },

        queueLabel(name) {
            return this.$tc(`mvx-active-campaign.dashboard.queues.${name}`);
        },

        formatDate(value) {
            return value ? Shopware.Utils.format.date(value) : this.$tc('mvx-active-campaign.dashboard.never');
        },

        retryFailed(connection) {
            this.busy = `${connection.id}-retry`;

            return this.mvxActiveCampaignAdminService
                .retryFailed(connection.id)
                .then((result) => {
                    this.createNotificationSuccess({
                        message: this.$tc('mvx-active-campaign.dashboard.retried', result.requeued, { count: result.requeued }),
                    });

                    return this.load(true);
                })
                .catch(() => this.createNotificationError({ message: this.$tc('mvx-active-campaign.dashboard.actionFailed') }))
                .finally(() => {
                    this.busy = null;
                });
        },

        resync(connection) {
            this.busy = `${connection.id}-resync`;

            return this.mvxActiveCampaignAdminService
                .startResync(connection.id)
                .then(() => {
                    this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.sync.started') });

                    return this.load(true);
                })
                .catch(() => this.createNotificationError({ message: this.$tc('mvx-active-campaign.dashboard.actionFailed') }))
                .finally(() => {
                    this.busy = null;
                });
        },

        failedRoute(connection) {
            return { name: 'mvx.active.campaign.syncRecords', query: { connectionId: connection.id, status: 'failed' } };
        },

        connectionRoute(connection, tab = null) {
            return { name: 'mvx.active.campaign.connectionDetail', params: { id: connection.id }, query: tab ? { tab } : {} };
        },
    },
});
