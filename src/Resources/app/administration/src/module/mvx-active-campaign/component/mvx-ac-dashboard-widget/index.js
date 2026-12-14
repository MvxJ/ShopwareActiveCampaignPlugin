import template from './mvx-ac-dashboard-widget.html.twig';
import { fromMinorUnits } from '../../report-metrics';

/**
 * Shopware dashboard card: revenue recorded in ActiveCampaign in the last 30 days (primary, not
 * attributed) and the revenue attributed by campaign code (secondary, only when orders match). Reads
 * the local snapshot and the shop orders only.
 */
Shopware.Component.register('mvx-ac-dashboard-widget', {
    template,

    inject: ['mvxActiveCampaignAdminService'],

    data() {
        return {
            isLoading: true,
            connections: [],
        };
    },

    created() {
        this.mvxActiveCampaignAdminService
            .getReportWidget()
            .then((data) => {
                this.connections = data.connections || [];
            })
            .catch(() => {
                this.connections = [];
            })
            .finally(() => {
                this.isLoading = false;
            });
    },

    methods: {
        acAvailable(connection) {
            return connection.acRevenue.status !== 'unavailable';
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
            return value ? Shopware.Utils.format.date(value) : null;
        },
    },
});
