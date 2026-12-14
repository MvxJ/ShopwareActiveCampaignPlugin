import template from './mvx-active-campaign-field-mapping-modal.html.twig';
import { CONSTANT, TRANSFORMATIONS, fieldLabel, sourceLabel } from '../../field-mapping';

// transformations that webhooks can reverse (direction in / both)
const REVERSIBLE = ['trim', 'boolean', 'valueMap', 'dateFormat'];

function toEditable(transformation) {
    const options = { ...(transformation.options || {}) };
    if (options.map && typeof options.map === 'object') {
        options.map = Object.entries(options.map).map(([from, to]) => `${from}=${to}`).join('\n');
    }

    return { type: transformation.type, options };
}

function toStored(transformation) {
    const keys = TRANSFORMATIONS[transformation.type] || [];
    const options = {};
    keys.forEach((key) => {
        const value = transformation.options[key];
        if (value === undefined || value === null || (value === '' && key !== 'value' && key !== 'separator')) {
            return;
        }
        if (key === 'map') {
            options.map = Object.fromEntries(String(value).split('\n').filter((line) => line.includes('='))
                .map((line) => [line.slice(0, line.indexOf('=')).trim(), line.slice(line.indexOf('=') + 1).trim()]));
        } else if (key === 'length') {
            options.length = parseInt(value, 10);
        } else {
            options[key] = String(value);
        }
    });

    return Object.keys(options).length > 0 ? { type: transformation.type, options } : { type: transformation.type };
}

/**
 * Edits one field mapping: source (or constant), ActiveCampaign field and the ordered
 * transformations. Saved through the DAL repository.
 */
Shopware.Component.register('mvx-active-campaign-field-mapping-modal', {
    template,

    inject: ['repositoryFactory'],

    mixins: [Shopware.Mixin.getByName('notification')],

    emits: ['close', 'saved'],

    props: {
        mapping: {
            type: Object,
            required: true,
        },
        sources: {
            type: Array,
            required: true,
        },
        fields: {
            type: Array,
            required: true,
        },
    },

    data() {
        return {
            sourcePath: this.mapping.sourceType === 'constant' ? CONSTANT : this.mapping.sourcePath,
            constantValue: this.mapping.sourceType === 'constant' ? this.mapping.sourcePath : '',
            targetField: this.mapping.targetField || null,
            transformations: (this.mapping.transformations || []).map(toEditable),
            direction: this.mapping.direction || 'out',
            newTransformation: null,
            isSaving: false,
        };
    },

    computed: {
        sourceOptions() {
            return [
                { value: CONSTANT, label: this.$tc('mvx-active-campaign.fieldMapping.constant') },
                ...this.sources.map((source) => ({ value: source.path, label: sourceLabel(source, this.$tc.bind(this)) })),
            ];
        },

        fieldOptions() {
            return this.fields.map((field) => ({ value: `field:${field.id}`, label: fieldLabel(field) }));
        },

        transformationOptions() {
            return Object.keys(TRANSFORMATIONS).map((type) => ({
                value: type,
                label: this.$tc(`mvx-active-campaign.fieldMapping.transformation.${type}`),
            }));
        },

        isConstant() {
            return this.sourcePath === CONSTANT;
        },

        // webhooks write only customer fields marked "inbound" by the source catalog
        canReadFromActiveCampaign() {
            const source = this.sources.find((item) => item.path === this.sourcePath);

            return (this.mapping.targetObject || 'contact') === 'contact' && !this.isConstant && !!source?.inbound
                && this.transformations.every((transformation) => REVERSIBLE.includes(transformation.type));
        },

        directionOptions() {
            return ['out', 'in', 'both']
                .filter((value) => value === 'out' || this.canReadFromActiveCampaign)
                .map((value) => ({ value, label: this.$tc(`mvx-active-campaign.fieldMapping.direction.${value}`) }));
        },

        canSave() {
            return !!this.targetField && (this.isConstant ? this.constantValue !== '' : !!this.sourcePath);
        },
    },

    methods: {
        optionKeys(type) {
            return TRANSFORMATIONS[type] || [];
        },

        addTransformation(type) {
            if (type) {
                this.transformations.push({ type, options: {} });
            }
            this.newTransformation = null;
        },

        move(index, delta) {
            const target = index + delta;
            if (target < 0 || target >= this.transformations.length) {
                return;
            }
            const items = [...this.transformations];
            [items[index], items[target]] = [items[target], items[index]];
            this.transformations = items;
        },

        remove(index) {
            this.transformations.splice(index, 1);
        },

        onSave() {
            const field = this.fields.find((item) => `field:${item.id}` === this.targetField);
            const source = this.sources.find((item) => item.path === this.sourcePath);
            const mapping = this.mapping;
            mapping.sourceType = this.isConstant ? 'constant' : source?.sourceType || 'field';
            mapping.sourcePath = this.isConstant ? this.constantValue : this.sourcePath;
            mapping.targetField = this.targetField;
            mapping.targetFieldLabel = field ? field.title : mapping.targetFieldLabel;
            mapping.targetFieldType = field ? field.type : mapping.targetFieldType;
            mapping.transformations = this.transformations.map(toStored);
            mapping.direction = this.canReadFromActiveCampaign ? this.direction : 'out';
            this.isSaving = true;

            return this.repositoryFactory
                .create('activecampaign_field_mapping')
                .save(mapping)
                .then(() => this.$emit('saved'))
                .catch((error) => {
                    this.createNotificationError({
                        message: error?.response?.data?.errors?.[0]?.detail || this.$tc('mvx-active-campaign.fieldMapping.saveFailed'),
                    });
                })
                .finally(() => {
                    this.isSaving = false;
                });
        },
    },
});
