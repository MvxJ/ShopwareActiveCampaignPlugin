import template from './sw-cms-el-mvx-ac-form.html.twig';
import { STANDARD_TARGETS, normalizeRows } from '../../../form-config';

const { Mixin } = Shopware;

/**
 * Editor preview of the native form elements: a static form with the configured fields and texts.
 */
Shopware.Component.register('sw-cms-el-mvx-ac-form', {
    template,

    mixins: [Mixin.getByName('cms-element')],

    computed: {
        config() {
            return this.element.config || {};
        },

        rows() {
            return normalizeRows(this.config.fields ? this.config.fields.value : [], this.element.type);
        },

        hint() {
            if (!this.config.connectionId || !this.config.connectionId.value) {
                return this.$tc('mvx-active-campaign.cms.preview.noConnection');
            }

            return '';
        },

        showConsent() {
            return !!(this.config.listId && this.config.listId.value) || !!(this.config.consent && this.config.consent.value);
        },
    },

    created() {
        this.initElementConfig(this.element.type);
        // a new element gets its default rows (the default config holds none, see form-config.js)
        if (this.element.config && this.element.config.fields && (!Array.isArray(this.element.config.fields.value) || this.element.config.fields.value.length === 0)) {
            this.element.config.fields.value = normalizeRows([], this.element.type);
        }
    },

    methods: {
        rowLabel(row) {
            if (row.label) {
                return row.label;
            }

            return STANDARD_TARGETS.includes(row.target) ? this.$tc(`mvx-active-campaign.cms.config.target.${row.target}`) : row.target;
        },
    },
});
