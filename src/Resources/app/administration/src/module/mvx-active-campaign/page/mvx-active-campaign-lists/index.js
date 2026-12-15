import template from './mvx-active-campaign-lists.html.twig';

const { Criteria } = Shopware.Data;

/**
 * List mapping editor of a connection: which ActiveCampaign list a newsletter recipient or customer
 * joins, per sales channel, language and customer group. Rows without a match use the default list.
 */
Shopware.Component.register('mvx-active-campaign-lists', {
    template,

    inject: ['repositoryFactory', 'mvxActiveCampaignRuleService', 'acl'],

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
        connectionId: {
            type: String,
            required: true,
        },
    },

    data() {
        return {
            connection: null,
            mappings: null,
            lists: [],
            listsFailed: false,
            isLoading: true,
            isSaving: false,
            deleted: [],
            labelsMapping: null,
            labelsLanguageId: Shopware.Context.api.systemLanguageId,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('activecampaign_list_mapping');
        },

        canEdit() {
            return this.acl.can('activecampaign.editor');
        },

        audienceOptions() {
            return ['newsletter', 'customer', 'any'].map((value) => ({ value, label: this.$tc(`mvx-active-campaign.lists.audiences.${value}`) }));
        },

        listOptions() {
            return this.lists.map((list) => ({ value: String(list.id), label: `${list.name} (#${list.id})` }));
        },

        salesChannelCriteria() {
            const criteria = new Criteria(1, 25);
            criteria.addFilter(Criteria.equals('activeCampaignConnections.id', this.connectionId));

            return criteria;
        },

        defaultListLabel() {
            const id = this.connection && this.connection.defaultListId;
            if (!id) {
                return this.$tc('mvx-active-campaign.lists.noDefault');
            }
            const list = this.lists.find((entry) => String(entry.id) === String(id));

            return list ? `${list.name} (#${id})` : `#${id}`;
        },
    },

    created() {
        this.load();
    },

    methods: {
        load() {
            this.isLoading = true;
            this.deleted = [];
            const criteria = new Criteria(1, 500);
            criteria.addFilter(Criteria.equals('connectionId', this.connectionId));
            criteria.addSorting(Criteria.sort('createdAt', 'ASC'));

            const lists = this.mvxActiveCampaignRuleService
                .options(this.connectionId)
                .then((options) => {
                    this.lists = options.lists || [];
                    this.listsFailed = this.lists.length === 0;
                })
                .catch(() => {
                    this.listsFailed = true;
                });

            return Promise.all([
                this.repositoryFactory.create('activecampaign_connection').get(this.connectionId),
                this.repository.search(criteria),
                lists,
            ])
                .then(([connection, mappings]) => {
                    this.connection = connection;
                    this.mappings = mappings;
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        addRow() {
            const mapping = this.repository.create();
            mapping.connectionId = this.connectionId;
            mapping.audience = 'any';
            mapping.active = true;
            mapping.requiresConsent = true;
            mapping.customerManageable = false;
            mapping.offerAtSignup = false;
            mapping.position = 0;
            this.mappings.add(mapping);
        },

        removeRow(mapping) {
            this.mappings.remove(mapping.id);
            if (!mapping.isNew()) {
                this.deleted.push(mapping.id);
            }
        },

        onListChange(mapping, listId) {
            mapping.listId = listId;
            const list = this.lists.find((entry) => String(entry.id) === String(listId));
            mapping.listName = list ? list.name : null;
        },

        onManageableChange(mapping, value) {
            mapping.customerManageable = value;
            if (!value) {
                mapping.offerAtSignup = false;
            }
        },

        openLabels(mapping) {
            this.labelsLanguageId = Shopware.Context.api.systemLanguageId;
            this.labelsMapping = mapping;
        },

        closeLabels() {
            this.labelsMapping = null;
        },

        labelText(field) {
            const labels = (this.labelsMapping && this.labelsMapping.labels) || {};
            const entry = labels[this.labelsLanguageId] || {};

            return entry[field] || '';
        },

        setLabelText(field, value) {
            const labels = { ...((this.labelsMapping && this.labelsMapping.labels) || {}) };
            const entry = { ...(labels[this.labelsLanguageId] || {}), [field]: value || '' };
            if (!entry.label && !entry.description) {
                delete labels[this.labelsLanguageId];
            } else {
                labels[this.labelsLanguageId] = entry;
            }
            this.labelsMapping.labels = Object.keys(labels).length ? labels : null;
        },

        save() {
            this.isSaving = true;
            const context = Shopware.Context.api;

            return Promise.all(this.deleted.map((id) => this.repository.delete(id, context)))
                .then(() => this.repository.saveAll(this.mappings, context))
                .then(() => {
                    this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.lists.saved') });

                    return this.load();
                })
                .catch(() => this.createNotificationError({ message: this.$tc('mvx-active-campaign.lists.saveFailed') }))
                .finally(() => {
                    this.isSaving = false;
                });
        },
    },
});
