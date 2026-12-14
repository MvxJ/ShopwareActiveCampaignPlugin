import template from './sw-cms-el-config-mvx-ac-form-embed.html.twig';

const { Mixin } = Shopware;

export const FORM_TYPES = ['inline', 'floating-bar', 'floating-box', 'modal'];

/**
 * Settings of the embedded form: connection, form, form type (as set up in ActiveCampaign), embed
 * host and visibility. No ActiveCampaign script runs in the administration.
 */
Shopware.Component.register('sw-cms-el-config-mvx-ac-form-embed', {
    template,

    mixins: [Mixin.getByName('cms-element'), Mixin.getByName('mvx-ac-cms-connection')],

    computed: {
        formOptions() {
            return (this.acOptions ? this.acOptions.forms : []).map((form) => ({ value: String(form.id), label: `${form.name} (#${form.id})` }));
        },

        typeOptions() {
            return FORM_TYPES.map((value) => ({ value, label: this.$tc(`mvx-active-campaign.cms.config.formType.${value}`) }));
        },

        visibilityOptions() {
            return ['all', 'guests', 'notSubscribed'].map((value) => ({ value, label: this.$tc(`mvx-active-campaign.cms.config.visibility.${value}`) }));
        },
    },

    created() {
        this.initElementConfig('mvx-ac-form-embed');
        this.loadConnections();
    },

    methods: {
        onAcOptionsLoaded(options) {
            if (!this.element.config.embedHost.value && options.embedHostSuggestion) {
                this.element.config.embedHost.value = options.embedHostSuggestion;
            }
        },

        onFormChange(value) {
            this.element.config.formId.value = value || null;
            const form = (this.acOptions ? this.acOptions.forms : []).find((item) => String(item.id) === String(value));
            this.element.config.formName.value = form ? form.name : '';
        },
    },
});
