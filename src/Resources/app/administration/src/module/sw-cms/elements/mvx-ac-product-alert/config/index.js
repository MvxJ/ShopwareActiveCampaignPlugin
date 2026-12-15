import template from './sw-cms-el-config-mvx-ac-product-alert.html.twig';

const { Mixin } = Shopware;

/**
 * Config of the product alert element: the product (not needed on product page layouts) and an
 * optional title.
 */
Shopware.Component.register('sw-cms-el-config-mvx-ac-product-alert', {
    template,

    mixins: [Mixin.getByName('cms-element')],

    created() {
        this.initElementConfig('mvx-ac-product-alert');
    },

    methods: {
        onProductChange(productId) {
            this.element.config.product.value = productId || null;
            this.$emit('element-update', this.element);
        },

        onTitleChange(title) {
            this.element.config.title.value = title || '';
            this.$emit('element-update', this.element);
        },
    },
});
