import template from './mvx-active-campaign-field-mapping-card.html.twig';

const { Criteria } = Shopware.Data;

/**
 * Field mapping summary on the connection page: number of mappings, the resync prompt and the
 * link to the mapping page.
 */
Shopware.Component.register('mvx-active-campaign-field-mapping-card', {
    template,

    inject: ['repositoryFactory'],

    props: {
        connectionId: {
            type: String,
            required: true,
        },
        changedAt: {
            type: [String, Date],
            required: false,
            default: null,
        },
    },

    data() {
        return {
            total: 0,
            isLoading: false,
        };
    },

    watch: {
        connectionId() {
            this.load();
        },
    },

    created() {
        this.load();
    },

    methods: {
        load() {
            const criteria = new Criteria(1, 1);
            criteria.addFilter(Criteria.equals('connectionId', this.connectionId));
            criteria.setTotalCountMode(1);
            this.isLoading = true;

            return this.repositoryFactory
                .create('activecampaign_field_mapping')
                .search(criteria)
                .then((result) => {
                    this.total = result.total;
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },
    },
});
