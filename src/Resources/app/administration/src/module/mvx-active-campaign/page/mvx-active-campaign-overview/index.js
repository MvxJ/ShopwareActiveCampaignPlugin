import template from './mvx-active-campaign-overview.html.twig';
import './mvx-active-campaign-overview.scss';

Shopware.Component.register('mvx-active-campaign-overview', {
    template,

    inject: ['mvxActiveCampaignStatusService', 'acl'],

    data() {
        return {
            isLoading: true,
            loadFailed: false,
            version: null,
            modules: [],
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    computed: {
        configRoute() {
            return { name: 'sw.extension.config', params: { namespace: 'MvxActiveCampaign' } };
        },
    },

    created() {
        this.loadStatus();
    },

    methods: {
        loadStatus() {
            this.isLoading = true;
            this.loadFailed = false;

            return this.mvxActiveCampaignStatusService
                .getStatus()
                .then((status) => {
                    this.version = status.version;
                    this.modules = Object.entries(status.modules).map(([name, enabled]) => ({ name, enabled }));
                })
                .catch(() => {
                    this.loadFailed = true;
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        moduleLabel(name) {
            return this.$tc(`mvx-active-campaign.modules.${name}`);
        },
    },
});
