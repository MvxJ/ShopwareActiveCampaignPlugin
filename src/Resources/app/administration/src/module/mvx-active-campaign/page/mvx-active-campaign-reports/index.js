import template from './mvx-active-campaign-reports.html.twig';
import './mvx-active-campaign-reports.scss';
import {
    RANGE_PRESETS, automationRow, campaignRow, closestRevenuePeriod, fromMinorUnits, goalRow, presetRange, revenueSeries,
} from '../../report-metrics';

const TABS = ['campaigns', 'automations', 'goals', 'ecommerce'];

/**
 * ActiveCampaign reports (Marketing > ActiveCampaign > Reports). Every number comes from the local
 * snapshot or the shop orders; "Refresh" only queues a snapshot refresh on the bulk lane.
 */
Shopware.Component.register('mvx-active-campaign-reports', {
    template,

    inject: ['mvxActiveCampaignAdminService', 'repositoryFactory', 'acl'],

    mixins: [Shopware.Mixin.getByName('notification')],

    data() {
        return {
            connectionId: null,
            preset: 30,
            range: presetRange(30),
            activeTab: 'campaigns',
            isLoading: false,
            summary: null,
            campaigns: [],
            automations: [],
            goals: [],
            conversions: [],
            ecommerce: null,
            sortBy: null,
            sortDirection: 'DESC',
            refreshing: false,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    computed: {
        canRefresh() {
            return this.acl.can('activecampaign.editor');
        },

        canSeeSales() {
            return this.acl.can('order:read');
        },

        tabs() {
            return TABS.filter((tab) => tab !== 'ecommerce' || this.canSeeSales);
        },

        presetOptions() {
            return [
                ...RANGE_PRESETS.map((days) => ({ value: days, label: this.$tc('mvx-active-campaign.reports.lastDays', days, { days }) })),
                { value: 0, label: this.$tc('mvx-active-campaign.reports.custom') },
            ];
        },

        states() {
            return (this.summary && this.summary.states) || {};
        },

        run() {
            return this.states.run || null;
        },

        lastFetchedAt() {
            const dates = Object.entries(this.states)
                .filter(([kind, state]) => kind !== 'run' && state.fetchedAt)
                .map(([, state]) => state.fetchedAt)
                .sort();

            return dates.length ? dates[dates.length - 1] : null;
        },

        campaignColumns() {
            return this.columns(['name', 'sentAt', 'sent', 'openRate', 'clickRate', 'unsubscribeRate', 'bounces'], 'campaigns');
        },

        automationColumns() {
            return this.columns(['name', 'status', 'entered', 'exited', 'active'], 'automations');
        },

        goalColumns() {
            return this.columns(['name', 'parentName', 'completed', 'entered', 'rate'], 'goals');
        },

        conversionColumns() {
            return this.columns(['name', 'total', 'last30Days'], 'conversions');
        },

        sortedCampaigns() {
            return this.sorted(this.campaigns);
        },

        sortedAutomations() {
            return this.sorted(this.automations);
        },

        sortedGoals() {
            return this.sorted(this.goals);
        },

        revenuePeriod() {
            return closestRevenuePeriod(this.range.from, this.range.to);
        },

        acRevenue() {
            return ((this.ecommerce && this.ecommerce.acRevenue) || {})[this.revenuePeriod] || [];
        },

        acRevenueUnavailable() {
            const state = this.ecommerce && this.ecommerce.acRevenueState;

            return !!state && state.status === 'unavailable';
        },

        attributed() {
            return (this.ecommerce && this.ecommerce.attributed) || { revenue: 0, orders: 0, days: [], campaigns: [], currency: 'EUR' };
        },

        averageOrderValue() {
            return this.attributed.orders > 0 ? this.attributed.revenue / this.attributed.orders : 0;
        },

        chartSeries() {
            return [{ name: this.$tc('mvx-active-campaign.reports.ecommerce.attributedRevenue'), data: revenueSeries(this.attributed.days) }];
        },

        chartOptions() {
            return {
                xaxis: { type: 'datetime', min: Date.parse(`${this.range.from}T00:00:00Z`), max: Date.parse(`${this.range.to}T00:00:00Z`) },
                yaxis: { min: 0, labels: { formatter: (value) => this.money(value, this.attributed.currency) } },
            };
        },
    },

    created() {
        this.repositoryFactory.create('activecampaign_connection').search(new Shopware.Data.Criteria(1, 1)).then((result) => {
            const first = result.first();
            if (first && !this.connectionId) {
                this.connectionId = first.id;
                this.load();
            }
        });
    },

    methods: {
        columns(names, tab) {
            const numeric = ['sent', 'openRate', 'clickRate', 'unsubscribeRate', 'bounces', 'entered', 'exited', 'active', 'completed', 'rate', 'total', 'last30Days'];

            return names.map((property) => ({
                property,
                label: this.$tc(`mvx-active-campaign.reports.${tab}.columns.${property}`),
                align: numeric.includes(property) ? 'right' : 'left',
                sortable: true,
                primary: property === 'name',
            }));
        },

        sorted(rows) {
            if (!this.sortBy) {
                return rows;
            }
            const direction = this.sortDirection === 'ASC' ? 1 : -1;

            return [...rows].sort((a, b) => {
                const left = a[this.sortBy] ?? -Infinity;
                const right = b[this.sortBy] ?? -Infinity;
                if (typeof left === 'string' || typeof right === 'string') {
                    return String(left).localeCompare(String(right)) * direction;
                }

                return (left - right) * direction;
            });
        },

        onSort(column) {
            this.sortDirection = this.sortBy === column.property && this.sortDirection === 'DESC' ? 'ASC' : 'DESC';
            this.sortBy = column.property;
        },

        onConnectionChange(id) {
            this.connectionId = id;
            this.load();
        },

        onPresetChange(days) {
            this.preset = days;
            if (days > 0) {
                this.range = presetRange(days);
                this.load();
            }
        },

        onDateChange(field, value) {
            if (!value) {
                return;
            }
            this.preset = 0;
            this.range = { ...this.range, [field]: String(value).slice(0, 10) };
            this.load();
        },

        onTabChange(item) {
            const name = typeof item === 'string' ? item : item && item.name;
            if (TABS.includes(name)) {
                this.activeTab = name;
                this.sortBy = null;
            }
        },

        load() {
            if (!this.connectionId) {
                return Promise.resolve();
            }
            const service = this.mvxActiveCampaignAdminService;
            const id = this.connectionId;
            this.isLoading = true;

            return Promise.all([
                service.getReportSummary(id),
                service.getReport(id, 'campaign', this.range),
                service.getReport(id, 'automation'),
                service.getReport(id, 'goal'),
                service.getReport(id, 'conversion'),
                this.canSeeSales ? service.getReportEcommerce(id, this.range) : Promise.resolve(null),
            ])
                .then(([summary, campaigns, automations, goals, conversions, ecommerce]) => {
                    this.summary = summary;
                    this.campaigns = (campaigns.data || []).map(campaignRow);
                    this.automations = (automations.data || []).map(automationRow);
                    this.goals = (goals.data || []).map(goalRow);
                    this.conversions = conversions.data || [];
                    this.ecommerce = ecommerce;
                })
                .catch(() => this.createNotificationError({ message: this.$tc('mvx-active-campaign.reports.loadError') }))
                .finally(() => {
                    this.isLoading = false;
                });
        },

        refresh() {
            this.refreshing = true;

            return this.mvxActiveCampaignAdminService
                .refreshReport(this.connectionId)
                .then((result) => {
                    if (result.queued) {
                        this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.reports.refreshQueued') });
                    } else {
                        this.createNotificationInfo({ message: this.$tc('mvx-active-campaign.reports.refreshRecent') });
                    }

                    return this.load();
                })
                .catch(() => this.createNotificationError({ message: this.$tc('mvx-active-campaign.dashboard.actionFailed') }))
                .finally(() => {
                    this.refreshing = false;
                });
        },

        state(kind) {
            return this.states[kind] || null;
        },

        stateHint(kind) {
            const state = this.state(kind);
            if (!state || state.status === 'ok') {
                return null;
            }

            return this.$tc(`mvx-active-campaign.reports.states.${state.status}`, 0, { message: state.message || '' });
        },

        percent(value) {
            return value === null || value === undefined ? '–' : `${value.toLocaleString()} %`;
        },

        money(value, currency) {
            try {
                return Shopware.Utils.format.currency(Number(value) || 0, currency || 'EUR');
            } catch {
                return `${(Number(value) || 0).toFixed(2)} ${currency || ''}`;
            }
        },

        minorMoney(value, currency) {
            return this.money(fromMinorUnits(value), currency);
        },

        formatDate(value) {
            return value ? Shopware.Utils.format.date(value) : '–';
        },
    },
});
