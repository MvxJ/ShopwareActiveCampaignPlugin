// Storefront entry point (one build for Shopware 6.6 and 6.7).
import MvxActiveCampaignTrackingPlugin from './plugin/tracking.plugin';
import MvxActiveCampaignFormPlugin from './plugin/form.plugin';
import MvxActiveCampaignEmbedPlugin from './plugin/embed.plugin';
import MvxActiveCampaignProductAlertPlugin from './plugin/product-alert.plugin';

window.PluginManager.register('MvxActiveCampaignTracking', MvxActiveCampaignTrackingPlugin, '[data-mvx-active-campaign-tracking]');
// option attributes: data-mvx-ac-form-options, data-mvx-ac-embed-options, data-mvx-ac-product-alert-options
window.PluginManager.register('MvxAcForm', MvxActiveCampaignFormPlugin, '[data-mvx-ac-form]');
window.PluginManager.register('MvxAcEmbed', MvxActiveCampaignEmbedPlugin, '[data-mvx-ac-embed]');
window.PluginManager.register('MvxAcProductAlert', MvxActiveCampaignProductAlertPlugin, '[data-mvx-ac-product-alert]');
