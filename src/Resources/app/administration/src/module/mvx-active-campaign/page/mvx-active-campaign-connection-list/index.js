import template from './mvx-active-campaign-connection-list.html.twig';

const { Criteria } = Shopware.Data;

Shopware.Component.register('mvx-active-campaign-connection-list', {
    template,

    inject: ['repositoryFactory', 'acl'],

    data() {
        return {
            connections: null,
            isLoading: true,
            total: 0,
            deleteConnection: null,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    computed: {
        connectionRepository() {
            return this.repositoryFactory.create('activecampaign_connection');
        },

        columns() {
            return [
                {
                    property: 'name',
                    label: this.$tc('mvx-active-campaign.connection.list.columnName'),
                    routerLink: 'mvx.active.campaign.connectionDetail',
                    primary: true,
                },
                { property: 'apiUrl', label: this.$tc('mvx-active-campaign.connection.list.columnApiUrl') },
                { property: 'salesChannels', label: this.$tc('mvx-active-campaign.connection.list.columnSalesChannels'), sortable: false },
                { property: 'status', label: this.$tc('mvx-active-campaign.connection.list.columnStatus') },
                { property: 'lastTestedAt', label: this.$tc('mvx-active-campaign.connection.list.columnLastTest') },
                { property: 'active', label: this.$tc('mvx-active-campaign.connection.list.columnActive'), align: 'center' },
            ];
        },

        criteria() {
            const criteria = new Criteria(1, 25);
            criteria.addAssociation('salesChannels');
            criteria.addSorting(Criteria.sort('name', 'ASC'));

            return criteria;
        },
    },

    created() {
        this.loadConnections();
    },

    methods: {
        loadConnections() {
            this.isLoading = true;

            return this.connectionRepository
                .search(this.criteria, Shopware.Context.api)
                .then((result) => {
                    this.connections = result;
                    this.total = result.total;
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        salesChannelNames(connection) {
            return (connection.salesChannels || []).map((salesChannel) => salesChannel.translated?.name || salesChannel.name).join(', ');
        },

        statusVariant(status) {
            return { ok: 'success', untested: 'neutral' }[status] || 'danger';
        },

        statusLabel(status) {
            return this.$tc(`mvx-active-campaign.connection.status.${status}`);
        },

        formatDate(value) {
            return value ? Shopware.Utils.format.date(value) : '-';
        },

        onDeleted() {
            this.deleteConnection = null;
            this.loadConnections();
        },
    },
});
