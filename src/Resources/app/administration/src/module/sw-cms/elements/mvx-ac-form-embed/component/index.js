import template from './sw-cms-el-mvx-ac-form-embed.html.twig';

const { Mixin } = Shopware;

/**
 * Editor preview of an embedded form: a static card with the form name and type (no ActiveCampaign
 * script in the administration).
 */
Shopware.Component.register('sw-cms-el-mvx-ac-form-embed', {
    template,

    mixins: [Mixin.getByName('cms-element')],

    computed: {
        config() {
            return this.element.config || {};
        },

        formLabel() {
            const id = this.config.formId && this.config.formId.value;
            if (!id) {
                return this.$tc('mvx-active-campaign.cms.preview.noForm');
            }
            const name = this.config.formName && this.config.formName.value;

            return name ? `${name} (#${id})` : `#${id}`;
        },

        typeLabel() {
            const type = (this.config.formType && this.config.formType.value) || 'inline';

            return this.$tc(`mvx-active-campaign.cms.config.formType.${type}`);
        },

        openUrl() {
            const host = this.config.embedHost && this.config.embedHost.value;
            const id = this.config.formId && this.config.formId.value;

            return host && id ? `https://${String(host).replace(/^https?:\/\//, '')}/app/forms/${id}` : null;
        },
    },

    created() {
        this.initElementConfig('mvx-ac-form-embed');
    },
});
