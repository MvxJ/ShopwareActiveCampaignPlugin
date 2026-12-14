import template from './mvx-active-campaign-log.html.twig';
import { logFilters } from '../../sync-filters';

const { Criteria } = Shopware.Data;

const LEVELS = ['notice', 'warning', 'error', 'critical', 'info'];
const CATEGORIES = ['api', 'sync', 'webhook', 'bulk', 'admin', 'auth', 'report', 'privacy'];

/**
 * Event log (activecampaign_log): warnings, errors and audited actions with filters and the
 * (redacted) context of an entry.
 */
Shopware.Component.register('mvx-active-campaign-log', {
    template,

    inject: ['repositoryFactory'],

    data() {
        return {
            items: null,
            total: 0,
            page: 1,
            limit: 25,
            isLoading: false,
            detail: null,
            filter: { connectionId: null, level: null, category: null, term: '', from: null, to: null },
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('activecampaign_log');
        },

        columns() {
            return [
                { property: 'createdAt', label: this.$tc('mvx-active-campaign.log.createdAt'), allowResize: true },
                { property: 'level', label: this.$tc('mvx-active-campaign.log.level'), allowResize: true },
                { property: 'category', label: this.$tc('mvx-active-campaign.log.category'), allowResize: true },
                { property: 'code', label: this.$tc('mvx-active-campaign.log.code'), allowResize: true },
                { property: 'message', label: this.$tc('mvx-active-campaign.log.message'), allowResize: true, sortable: false },
                { property: 'connection.name', label: this.$tc('mvx-active-campaign.records.connection'), allowResize: true, sortable: false },
            ];
        },

        levelOptions() {
            return LEVELS.map((value) => ({ value, label: this.$tc(`mvx-active-campaign.log.levels.${value}`) }));
        },

        categoryOptions() {
            return CATEGORIES.map((value) => ({ value, label: this.$tc(`mvx-active-campaign.log.categories.${value}`) }));
        },

        detailJson() {
            return this.detail ? JSON.stringify(this.detail.context || {}, null, 2) : '';
        },
    },

    created() {
        this.load();
    },

    methods: {
        load() {
            this.isLoading = true;
            const criteria = new Criteria(this.page, this.limit);
            logFilters(this.filter).forEach((filter) => criteria.addFilter(filter));
            criteria.addAssociation('connection');
            criteria.addSorting(Criteria.sort('createdAt', 'DESC'));
            criteria.setTotalCountMode(1);

            return this.repository
                .search(criteria)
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

        onPageChange({ page, limit }) {
            this.page = page;
            this.limit = limit;

            return this.load();
        },

        levelVariant(level) {
            return { error: 'danger', critical: 'danger', warning: 'warning', notice: 'info' }[level] || 'neutral';
        },

        formatDate(value) {
            return value ? Shopware.Utils.format.date(value) : '';
        },
    },
});
