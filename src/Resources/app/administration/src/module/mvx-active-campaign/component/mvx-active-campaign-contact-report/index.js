import template from './mvx-active-campaign-contact-report.html.twig';
import './mvx-active-campaign-contact-report.scss';

const STATUSES = ['synced', 'pending', 'failed', 'skipped'];

Shopware.Component.register('mvx-active-campaign-contact-report', {
    template,

    inject: ['mvxActiveCampaignSyncReportService', 'acl'],

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
        connectionId: {
            type: String,
            required: true,
        },
    },

    data() {
        return {
            report: null,
            page: 1,
            limit: 10,
            isLoading: false,
            isRetrying: false,
        };
    },

    computed: {
        counts() {
            return STATUSES.map((status) => ({ status, count: this.report?.counts?.[status] || 0 }));
        },

        failed() {
            return this.report?.failed || [];
        },

        pageCount() {
            return Math.max(1, Math.ceil((this.report?.failedTotal || 0) / this.limit));
        },

        canRetry() {
            return this.acl.can('mvx_active_campaign_connection.editor') && (this.report?.failedTotal || 0) > 0;
        },
    },

    watch: {
        connectionId() {
            this.page = 1;
            this.load();
        },
    },

    created() {
        this.load();
    },

    methods: {
        load() {
            this.isLoading = true;

            return this.mvxActiveCampaignSyncReportService
                .getReport(this.connectionId, { page: this.page, limit: this.limit })
                .then((report) => {
                    this.report = report;
                })
                .catch(() => {
                    this.report = null;
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        changePage(delta) {
            this.page = Math.min(this.pageCount, Math.max(1, this.page + delta));
            this.load();
        },

        recordRoute(row) {
            return row.entity === 'customer' ? { name: 'sw.customer.detail', params: { id: row.entityId } } : null;
        },

        statusLabel(status) {
            return this.$tc(`mvx-active-campaign.contactReport.status.${status}`);
        },

        onRetry() {
            this.isRetrying = true;

            return this.mvxActiveCampaignSyncReportService
                .retry(this.connectionId)
                .then((result) => {
                    this.createNotificationSuccess({
                        message: this.$tc('mvx-active-campaign.contactReport.retried', 0, { count: result.requeued }),
                    });

                    return this.load();
                })
                .catch(() => {
                    this.createNotificationError({ message: this.$tc('mvx-active-campaign.contactReport.retryFailed') });
                })
                .finally(() => {
                    this.isRetrying = false;
                });
        },
    },
});
