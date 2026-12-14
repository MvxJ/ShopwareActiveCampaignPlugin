// Storefront entry point (one build for Shopware 6.6 and 6.7).
import MvxActiveCampaignTrackingPlugin from './plugin/tracking.plugin';

window.PluginManager.register('MvxActiveCampaignTracking', MvxActiveCampaignTrackingPlugin, '[data-mvx-active-campaign-tracking]');
