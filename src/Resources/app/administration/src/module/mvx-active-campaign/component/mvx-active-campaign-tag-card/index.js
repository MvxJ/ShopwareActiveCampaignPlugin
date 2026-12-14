import template from './mvx-active-campaign-tag-card.html.twig';

const { Criteria } = Shopware.Data;

/**
 * Tag summary on the connection page: number of tag rules, the prefix, the re-check prompt and the
 * link to the tags page.
 */
Shopware.Component.register('mvx-active-campaign-tag-card', {
    template,

    inject: ['repositoryFactory'],

    props: {
        connectionId: {
            type: String,
            required: true,
        },
        prefix: {
            type: String,
            required: false,
            default: '',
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
                .create('activecampaign_tag_rule')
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
