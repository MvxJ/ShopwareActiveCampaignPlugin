import template from './mvx-active-campaign-field-create-modal.html.twig';
import { FIELD_TYPES, OPTION_TYPES, sourceLabel } from '../../field-mapping';

/**
 * Creates an ActiveCampaign custom field (type, options, lists) and the mapping from a Shopware
 * source in one step. The form is prefilled from the source: title, suggested type and options.
 */
Shopware.Component.register('mvx-active-campaign-field-create-modal', {
    template,

    inject: ['repositoryFactory', 'mvxActiveCampaignFieldMappingService'],

    mixins: [Shopware.Mixin.getByName('notification')],

    emits: ['close', 'created'],

    props: {
        connectionId: {
            type: String,
            required: true,
        },
        sources: {
            type: Array,
            required: true,
        },
        position: {
            type: Number,
            required: false,
            default: 0,
        },
    },

    data() {
        return {
            sourcePath: null,
            title: '',
            type: 'text',
            perstag: '',
            options: '',
            listIds: '',
            isSaving: false,
        };
    },

    computed: {
        sourceOptions() {
            return this.sources.map((source) => ({ value: source.path, label: sourceLabel(source, this.$tc.bind(this)) }));
        },

        typeOptions() {
            return FIELD_TYPES.map((value) => ({ value, label: this.$tc(`mvx-active-campaign.fieldMapping.type.${value}`) }));
        },

        hasOptions() {
            return OPTION_TYPES.includes(this.type);
        },

        canSave() {
            return this.title.trim() !== '';
        },
    },

    methods: {
        onSource(path) {
            this.sourcePath = path;
            const source = this.sources.find((item) => item.path === path);
            if (!source) {
                return;
            }
            this.title = sourceLabel(source, this.$tc.bind(this)).replace(/^[^:]+: /, '');
            this.type = source.suggestedType;
            this.options = (source.options || []).map((option) => `${option.value}=${option.label}`).join('\n');
        },

        parsedOptions() {
            return this.options.split('\n').map((line) => line.trim()).filter((line) => line !== '').map((line) => {
                const index = line.indexOf('=');

                return index < 0
                    ? { value: line, label: line }
                    : { value: line.slice(0, index).trim(), label: line.slice(index + 1).trim() };
            });
        },

        onCreate() {
            const source = this.sources.find((item) => item.path === this.sourcePath);
            this.isSaving = true;

            return this.mvxActiveCampaignFieldMappingService
                .createField(this.connectionId, {
                    title: this.title,
                    type: this.type,
                    perstag: this.perstag || null,
                    options: this.hasOptions ? this.parsedOptions() : [],
                    listIds: this.listIds.split(',').map((id) => parseInt(id, 10)).filter((id) => id > 0),
                })
                .then((result) => {
                    this.createNotificationSuccess({
                        message: this.$tc(result.created ? 'mvx-active-campaign.fieldMapping.fieldCreated' : 'mvx-active-campaign.fieldMapping.fieldExists', 0, {
                            title: result.field.title,
                        }),
                    });
                    if (!source) {
                        return result;
                    }
                    const repository = this.repositoryFactory.create('activecampaign_field_mapping');
                    const mapping = repository.create();
                    Object.assign(mapping, {
                        connectionId: this.connectionId,
                        targetObject: 'contact',
                        targetField: `field:${result.field.id}`,
                        targetFieldLabel: result.field.title,
                        targetFieldType: result.field.type,
                        sourceType: source.sourceType,
                        sourcePath: source.path,
                        direction: 'out',
                        active: true,
                        position: this.position,
                    });

                    return repository.save(mapping).then(() => result);
                })
                .then((result) => this.$emit('created', result))
                .catch((error) => {
                    this.createNotificationError({
                        message: error?.response?.data?.errors?.[0]?.detail || this.$tc('mvx-active-campaign.fieldMapping.actionFailed'),
                    });
                })
                .finally(() => {
                    this.isSaving = false;
                });
        },
    },
});
