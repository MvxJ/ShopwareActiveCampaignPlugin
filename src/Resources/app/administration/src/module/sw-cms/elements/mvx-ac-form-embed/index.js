import './component';
import './config';
import './preview';
import { embedDefaultConfig } from '../../form-config';

Shopware.Service('cmsService').registerCmsElement({
    name: 'mvx-ac-form-embed',
    label: 'mvx-active-campaign.cms.elements.embed',
    component: 'sw-cms-el-mvx-ac-form-embed',
    configComponent: 'sw-cms-el-config-mvx-ac-form-embed',
    previewComponent: 'sw-cms-el-preview-mvx-ac-form-embed',
    defaultConfig: embedDefaultConfig(),
});
