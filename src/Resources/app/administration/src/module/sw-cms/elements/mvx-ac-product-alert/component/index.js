import template from './sw-cms-el-mvx-ac-product-alert.html.twig';

const { Mixin } = Shopware;

/**
 * Editor preview of the product alert element: a static form.
 */
Shopware.Component.register('sw-cms-el-mvx-ac-product-alert', {
    template,

    mixins: [Mixin.getByName('cms-element')],

    computed: {
        title() {
            const title = this.element?.config?.title?.value;

            return title || this.$tc('mvx-active-campaign.cms.preview.productAlertTitle');
        },
    },

    created() {
        this.initElementConfig('mvx-ac-product-alert');
    },
});
