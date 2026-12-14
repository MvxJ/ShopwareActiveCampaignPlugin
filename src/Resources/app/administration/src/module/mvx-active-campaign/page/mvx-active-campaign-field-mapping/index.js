import template from './mvx-active-campaign-field-mapping.html.twig';
import './mvx-active-campaign-field-mapping.scss';
import { CONSTANT, OPTION_TYPES, fieldLabel, sourceLabel } from '../../field-mapping';

const { Criteria } = Shopware.Data;

Shopware.Component.register('mvx-active-campaign-field-mapping', {
    template,

    inject: ['repositoryFactory', 'acl', 'mvxActiveCampaignFieldMappingService', 'mvxActiveCampaignCrmService'],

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
            mappings: [],
            sources: [],
            fields: [],
            crmFields: { account: [], deal: [] },
            targetObject: 'contact',
            fetchedAt: null,
            isLoading: false,
            isWorking: false,
            editMapping: null,
            showCreateModal: false,
            showPreviewModal: false,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(this.connection?.name || null),
        };
    },

    computed: {
        mappingRepository() {
            return this.repositoryFactory.create('activecampaign_field_mapping');
        },

        connectionRepository() {
            return this.repositoryFactory.create('activecampaign_connection');
        },

        canEdit() {
            return this.acl.can('mvx_active_campaign_connection.editor');
        },

        isContact() {
            return this.targetObject === 'contact';
        },

        // the CRM targets (account, deal) need the CRM module on the connection and in the plan
        crmAllowed() {
            return !!this.connection?.moduleToggles?.crm && this.connection?.features?.crm !== 'unavailable';
        },

        targetOptions() {
            return ['contact', 'account', 'deal'].map((value) => ({
                value,
                label: this.$tc(`mvx-active-campaign.fieldMapping.target.${value}`),
            }));
        },

        activeFields() {
            return this.isContact ? this.fields : this.crmFields[this.targetObject] || [];
        },

        // order sources are read by deal mappings only
        activeSources() {
            return this.targetObject === 'deal' ? this.sources : this.sources.filter((source) => source.group !== 'order');
        },

        fieldsById() {
            return Object.fromEntries(this.activeFields.map((field) => [`field:${field.id}`, field]));
        },

        sourcesByPath() {
            return Object.fromEntries(this.sources.map((source) => [source.path, source]));
        },

        rows() {
            return this.mappings.map((mapping) => {
                const field = this.fieldsById[mapping.targetField];
                const source = this.sourcesByPath[mapping.sourcePath];

                return {
                    mapping,
                    source: mapping.sourceType === 'constant'
                        ? this.$tc('mvx-active-campaign.fieldMapping.constantValue', 0, { value: mapping.sourcePath })
                        : sourceLabel(source, this.$tc.bind(this)) || mapping.sourcePath,
                    target: field ? fieldLabel(field) : mapping.targetFieldLabel || mapping.targetField,
                    missingField: !field && mapping.targetField.startsWith('field:'),
                    transformations: (mapping.transformations || []).map((item) => item.type).join(' → '),
                    canSyncOptions: this.isContact && !!field && OPTION_TYPES.includes(field.type) && (source?.options || []).length > 0,
                };
            });
        },

        showResyncPrompt() {
            return !!this.connection?.fieldMappingChangedAt;
        },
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
            this.isLoading = true;

            return Promise.all([this.loadConnection(), this.loadMappings(), this.loadSources(), this.loadFields()]).finally(() => {
                this.isLoading = false;
            });
        },

        loadConnection() {
            return this.connectionRepository.get(this.connectionId).then((connection) => {
                this.connection = connection;
            });
        },

        loadMappings() {
            const criteria = new Criteria(1, 500);
            criteria.addFilter(Criteria.equals('connectionId', this.connectionId));
            criteria.addFilter(Criteria.equals('targetObject', this.targetObject));
            criteria.addSorting(Criteria.sort('position', 'ASC'));

            return this.mappingRepository.search(criteria).then((result) => {
                this.mappings = Array.from(result);
            });
        },

        loadSources() {
            return this.mvxActiveCampaignFieldMappingService.getSources(this.connectionId).then((result) => {
                this.sources = result.sources;
            });
        },

        loadFields() {
            return this.mvxActiveCampaignFieldMappingService.getFields(this.connectionId).then((result) => {
                this.fields = result.fields;
                this.fetchedAt = result.fetchedAt;
            });
        },

        applyCrmFields(data) {
            const fields = (items) => (items || []).map((item) => ({ id: item.id, title: item.name, type: item.status || 'text', perstag: '' }));
            this.crmFields = { account: fields(data.accountFields), deal: fields(data.dealFields) };
        },

        loadCrmFields() {
            return this.mvxActiveCampaignCrmService.metadata(this.connectionId).then((data) => this.applyCrmFields(data));
        },

        onTargetChange(target) {
            this.targetObject = target || 'contact';
            this.isLoading = true;

            return Promise.all([this.loadMappings(), this.isContact ? Promise.resolve() : this.loadCrmFields()]).finally(() => {
                this.isLoading = false;
            });
        },

        run(action, successMessage) {
            this.isWorking = true;

            return action()
                .then((result) => {
                    if (successMessage) {
                        this.createNotificationSuccess({ message: successMessage(result) });
                    }

                    return result;
                })
                .catch((error) => {
                    this.createNotificationError({
                        message: error?.response?.data?.errors?.[0]?.detail || this.$tc('mvx-active-campaign.fieldMapping.actionFailed'),
                    });
                })
                .finally(() => {
                    this.isWorking = false;
                });
        },

        onRefreshFields() {
            if (!this.isContact) {
                return this.run(
                    () => this.mvxActiveCampaignCrmService.refresh(this.connectionId),
                    () => this.$tc('mvx-active-campaign.fieldMapping.refreshed'),
                ).then((result) => {
                    if (result) {
                        this.applyCrmFields(result);
                    }
                });
            }

            return this.run(
                () => this.mvxActiveCampaignFieldMappingService.refreshFields(this.connectionId),
                () => this.$tc('mvx-active-campaign.fieldMapping.refreshed'),
            ).then((result) => {
                if (result) {
                    this.fields = result.fields;
                    this.fetchedAt = result.fetchedAt;
                }
            });
        },

        onCreateDefaults() {
            return this.run(
                () => this.mvxActiveCampaignFieldMappingService.createDefaults(this.connectionId),
                (result) => this.$tc('mvx-active-campaign.fieldMapping.defaultsCreated', 0, { count: result.created }),
            ).then(() => this.load());
        },

        onSyncOptions(row) {
            const field = this.fieldsById[row.mapping.targetField];

            return this.run(
                () => this.mvxActiveCampaignFieldMappingService.syncOptions(this.connectionId, field.id, row.mapping.sourcePath),
                (result) => this.$tc('mvx-active-campaign.fieldMapping.optionsSynced', 0, { count: result.added }),
            ).then(() => this.loadFields());
        },

        onResync(dismiss) {
            return this.run(
                () => this.mvxActiveCampaignFieldMappingService.resync(this.connectionId, dismiss),
                () => this.$tc(dismiss ? 'mvx-active-campaign.fieldMapping.resyncDismissed' : 'mvx-active-campaign.fieldMapping.resyncStarted'),
            ).then(() => this.loadConnection());
        },

        onAdd() {
            const mapping = this.mappingRepository.create();
            mapping.connectionId = this.connectionId;
            mapping.targetObject = this.targetObject;
            mapping.direction = 'out';
            mapping.active = true;
            mapping.sourceType = 'field';
            mapping.transformations = [];
            mapping.position = this.mappings.length;
            this.editMapping = mapping;
        },

        onEdit(mapping) {
            this.editMapping = mapping;
        },

        onToggleActive(mapping, active) {
            mapping.active = active;

            return this.saveMapping(mapping);
        },

        onDelete(mapping) {
            return this.run(() => this.mappingRepository.delete(mapping.id)).then(() => this.afterMappingChange());
        },

        saveMapping(mapping) {
            return this.run(() => this.mappingRepository.save(mapping)).then(() => this.afterMappingChange());
        },

        onMappingSaved() {
            this.editMapping = null;

            return this.afterMappingChange();
        },

        onFieldCreated() {
            this.showCreateModal = false;

            return Promise.all([this.loadFields(), this.afterMappingChange()]);
        },

        afterMappingChange() {
            return Promise.all([this.loadMappings(), this.loadConnection()]);
        },

        isConstant(mapping) {
            return mapping.sourceType === 'constant' || mapping.sourcePath === CONSTANT;
        },
    },
});
