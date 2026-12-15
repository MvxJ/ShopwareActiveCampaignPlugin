import { CATEGORY } from '../form-config';

const { Component } = Shopware;

const BLOCK_DEFAULTS = {
    marginBottom: '20px',
    marginTop: '20px',
    marginLeft: '20px',
    marginRight: '20px',
    sizingMode: 'boxed',
};

// One-slot blocks: the block preview shows the element preview of its slot.
[
    { name: 'mvx-ac-form', element: 'mvx-ac-form', label: 'mvx-active-campaign.cms.blocks.form' },
    { name: 'mvx-ac-newsletter', element: 'mvx-ac-newsletter', label: 'mvx-active-campaign.cms.blocks.newsletter' },
    { name: 'mvx-ac-form-embed', element: 'mvx-ac-form-embed', label: 'mvx-active-campaign.cms.blocks.embed' },
    { name: 'mvx-ac-product-alert', element: 'mvx-ac-product-alert', label: 'mvx-active-campaign.cms.blocks.productAlert' },
].forEach(({ name, element, label }) => {
    Component.register(`sw-cms-block-${name}`, {
        template: '<div class="sw-cms-block-mvx-ac-single"><slot name="content"></slot></div>',
    });
    Component.register(`sw-cms-preview-${name}`, {
        template: `<div class="sw-cms-preview-mvx-ac"><sw-cms-el-preview-${['mvx-ac-form-embed', 'mvx-ac-product-alert'].includes(element) ? element : 'mvx-ac-form'} /></div>`,
    });

    Shopware.Service('cmsService').registerCmsBlock({
        name,
        label,
        category: CATEGORY,
        component: `sw-cms-block-${name}`,
        previewComponent: `sw-cms-preview-${name}`,
        defaultConfig: BLOCK_DEFAULTS,
        slots: { content: element },
    });
});

// Text, image and a native form; one column on small screens.
Component.register('sw-cms-block-mvx-ac-text-image-form', {
    template: `<div class="sw-cms-block-mvx-ac-text-image-form">
        <div class="sw-cms-block-mvx-ac-text-image-form__column"><slot name="image"></slot></div>
        <div class="sw-cms-block-mvx-ac-text-image-form__column"><slot name="text"></slot></div>
        <div class="sw-cms-block-mvx-ac-text-image-form__column"><slot name="form"></slot></div>
    </div>`,
});
Component.register('sw-cms-preview-mvx-ac-text-image-form', {
    template: `<div class="sw-cms-preview-mvx-ac sw-cms-preview-mvx-ac--three">
        <div class="sw-cms-preview-mvx-ac__image"></div>
        <div class="sw-cms-preview-mvx-ac__text"><p>Lorem ipsum dolor sit amet.</p></div>
        <sw-cms-el-preview-mvx-ac-form />
    </div>`,
});
Shopware.Service('cmsService').registerCmsBlock({
    name: 'mvx-ac-text-image-form',
    label: 'mvx-active-campaign.cms.blocks.textImageForm',
    category: CATEGORY,
    component: 'sw-cms-block-mvx-ac-text-image-form',
    previewComponent: 'sw-cms-preview-mvx-ac-text-image-form',
    defaultConfig: BLOCK_DEFAULTS,
    slots: {
        image: {
            type: 'image',
            default: { config: { displayMode: { source: 'static', value: 'standard' } }, data: { media: { value: 'framework/assets/default/cms/preview_mountain_large.jpg', source: 'default' } } },
        },
        text: 'text',
        form: 'mvx-ac-newsletter',
    },
});
