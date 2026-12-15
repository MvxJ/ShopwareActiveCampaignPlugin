const { ApiService } = Shopware.Classes;

/**
 * SMS/WhatsApp consents of a connection: status with settings, fields and lists, save the settings
 * and create the SW_*_CONSENT fields.
 */
class MvxActiveCampaignChannelConsentService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignChannelConsentService';
    }

    path(connectionId, suffix = '') {
        return `_action/${this.getApiBasePath()}/channel-consents/${connectionId}${suffix ? `/${suffix}` : ''}`;
    }

    status(connectionId) {
        return this.httpClient.get(this.path(connectionId), { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    saveSettings(connectionId, settings) {
        return this.httpClient.put(this.path(connectionId, 'settings'), settings, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    createFields(connectionId) {
        return this.httpClient.post(this.path(connectionId, 'fields'), {}, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }
}

Shopware.Service().register('mvxActiveCampaignChannelConsentService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignChannelConsentService(initContainer.httpClient, container.loginService);
});
