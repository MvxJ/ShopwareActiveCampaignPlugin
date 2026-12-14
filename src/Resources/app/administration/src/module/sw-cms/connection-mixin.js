const { Criteria } = Shopware.Data;

/**
 * Connection choice of the ActiveCampaign CMS element configs: active connections, the only one is
 * the default, options of the chosen connection are loaded through the form service.
 */
Shopware.Mixin.register('mvx-ac-cms-connection', {
    inject: ['repositoryFactory', 'mvxActiveCampaignFormService'],

    data() {
        return {
            connections: [],
            acOptions: null,
            acOptionsLoading: false,
            acOptionsError: false,
        };
    },

    computed: {
        connectionOptions() {
            return this.connections.map((connection) => ({ value: connection.id, label: connection.name }));
        },
    },

    methods: {
        loadConnections() {
            const criteria = new Criteria(1, 50);
            criteria.addFilter(Criteria.equals('active', true));

            return this.repositoryFactory.create('activecampaign_connection')
                .search(criteria, Shopware.Context.api)
                .then((result) => {
                    this.connections = Array.from(result);
                    if (!this.element.config.connectionId.value && this.connections.length === 1) {
                        this.element.config.connectionId.value = this.connections[0].id;
                    }
                    this.loadAcOptions();
                })
                .catch(() => {
                    this.connections = [];
                });
        },

        loadAcOptions() {
            const connectionId = this.element.config.connectionId.value;
            this.acOptions = null;
            this.acOptionsError = false;
            if (!connectionId) {
                return Promise.resolve();
            }
            this.acOptionsLoading = true;

            return this.mvxActiveCampaignFormService.options(connectionId)
                .then((options) => {
                    this.acOptions = options;
                    this.onAcOptionsLoaded(options);
                })
                .catch(() => {
                    this.acOptionsError = true;
                })
                .finally(() => {
                    this.acOptionsLoading = false;
                });
        },

        onConnectionChange(connectionId) {
            this.element.config.connectionId.value = connectionId;
            this.loadAcOptions();
        },

        onAcOptionsLoaded() {},
    },
});
