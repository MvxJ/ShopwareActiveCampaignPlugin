import './component';
import './config';
import './preview';
import { nativeDefaultConfig } from '../../form-config';

Shopware.Service('cmsService').registerCmsElement({
    name: 'mvx-ac-form',
    label: 'mvx-active-campaign.cms.elements.form',
    component: 'sw-cms-el-mvx-ac-form',
    configComponent: 'sw-cms-el-config-mvx-ac-form',
    previewComponent: 'sw-cms-el-preview-mvx-ac-form',
    defaultConfig: nativeDefaultConfig(),
});
