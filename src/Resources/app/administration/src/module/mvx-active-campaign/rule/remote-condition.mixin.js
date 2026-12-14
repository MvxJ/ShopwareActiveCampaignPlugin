/**
 * Shared part of the list and score conditions: the connection select and the cached options
 * (lists, scores) of the selected connection.
 */
export default {
    inject: ['mvxActiveCampaignRuleService'],

    data() {
        return {
            connections: [],
            remoteOptions: { lists: [], scores: [] },
            isLoadingOptions: false,
        };
    },

    computed: {
        connectionOptions() {
            return this.connections.map((connection) => ({ value: connection.id, label: connection.name }));
        },

        connectionId() {
            return this.condition.value?.connectionId ?? null;
        },
    },

    created() {
        this.loadConnections();
    },

    methods: {
        setValue(key, value) {
            this.ensureValueExist();
            this.condition.value = { ...this.condition.value, [key]: value };
        },

        loadConnections() {
            return this.mvxActiveCampaignRuleService.connections().then((response) => {
                this.connections = response.connections ?? [];
                if (!this.connectionId && this.connections.length === 1) {
                    this.setValue('connectionId', this.connections[0].id);
                }

                return this.loadOptions();
            }).catch(() => {
                this.connections = [];
            });
        },

        loadOptions(refresh = false) {
            if (!this.connectionId) {
                this.remoteOptions = { lists: [], scores: [] };

                return Promise.resolve();
            }
            this.isLoadingOptions = true;
            const request = refresh
                ? this.mvxActiveCampaignRuleService.refresh(this.connectionId)
                : this.mvxActiveCampaignRuleService.options(this.connectionId);

            return request.then((response) => {
                this.remoteOptions = { lists: response.lists ?? [], scores: response.scores ?? [] };
            }).catch(() => {
                this.remoteOptions = { lists: [], scores: [] };
            }).finally(() => {
                this.isLoadingOptions = false;
            });
        },

        onConnectionChange(connectionId) {
            this.condition.value = { ...(this.condition.value ?? {}), connectionId, listIds: [], scoreId: null };
            this.loadOptions();
        },

        toOptions(items) {
            return items.map((item) => ({ value: item.id, label: `${item.name} (${item.id})` }));
        },
    },
};
