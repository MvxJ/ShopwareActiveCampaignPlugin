import { nativeDefaultConfig } from '../../form-config';

// Native form preset: e-mail and an optional first name; pick a list to subscribe to.
Shopware.Service('cmsService').registerCmsElement({
    name: 'mvx-ac-newsletter',
    label: 'mvx-active-campaign.cms.elements.newsletter',
    component: 'sw-cms-el-mvx-ac-form',
    configComponent: 'sw-cms-el-config-mvx-ac-form',
    previewComponent: 'sw-cms-el-preview-mvx-ac-form',
    defaultConfig: nativeDefaultConfig(),
});
