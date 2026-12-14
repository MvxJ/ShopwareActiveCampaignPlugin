import template from './mvx-active-campaign-overview.html.twig';
import './mvx-active-campaign-overview.scss';

Shopware.Component.register('mvx-active-campaign-overview', {
    template,

    inject: ['mvxActiveCampaignStatusService', 'mvxActiveCampaignReindexService', 'acl'],

    mixins: [Shopware.Mixin.getByName('notification')],

    data() {
        return {
            isLoading: true,
            loadFailed: false,
            version: null,
            modules: [],
            reindexTypes: ['contact', 'order', 'product', 'custom-object'],
            reindexing: null,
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

        reindex(type) {
            this.reindexing = type;

            return this.mvxActiveCampaignReindexService
                .reindex(type === 'all' ? [] : [type])
                .then(() => {
                    this.createNotificationSuccess({
                        message: this.$tc('mvx-active-campaign.overview.reindexStarted'),
                    });
                })
                .catch(() => {
                    this.createNotificationError({
                        message: this.$tc('mvx-active-campaign.overview.reindexFailed'),
                    });
                })
                .finally(() => {
                    this.reindexing = null;
                });
        },

        reindexLabel(type) {
            return this.$tc(`mvx-active-campaign.overview.reindexTypes.${type}`);
        },

        moduleLabel(name) {
            return this.$tc(`mvx-active-campaign.modules.${name}`);
        },
    },
});
