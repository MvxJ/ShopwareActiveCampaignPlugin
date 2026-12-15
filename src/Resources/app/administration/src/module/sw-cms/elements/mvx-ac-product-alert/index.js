import './component';
import './config';
import './preview';

// "Notify me" (back in stock, price drop) of a product: on product page layouts the page's product,
// elsewhere the product chosen in the config.
Shopware.Service('cmsService').registerCmsElement({
    name: 'mvx-ac-product-alert',
    label: 'mvx-active-campaign.cms.elements.productAlert',
    component: 'sw-cms-el-mvx-ac-product-alert',
    configComponent: 'sw-cms-el-config-mvx-ac-product-alert',
    previewComponent: 'sw-cms-el-preview-mvx-ac-product-alert',
    defaultConfig: {
        product: {
            source: 'static',
            value: null,
            required: false,
            entity: { name: 'product' },
        },
        title: {
            source: 'static',
            value: '',
        },
    },
});
