const { ApiService } = Shopware.Classes;

/**
 * Data of the Flow Builder action modals: connections with the flowBuilder module, cached lists,
 * automations and contact fields of a connection, and the refresh of those caches.
 */
class MvxActiveCampaignFlowService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignFlowService';
    }

    path(suffix) {
        return `_action/${this.getApiBasePath()}/flow/${suffix}`;
    }

    connections() {
        return this.httpClient
            .get(this.path('connections'), { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    options(connectionId) {
        return this.httpClient
            .get(this.path(`${connectionId}/options`), { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    refresh(connectionId) {
        return this.httpClient
            .post(this.path(`${connectionId}/refresh`), {}, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }
}

Shopware.Service().register('mvxActiveCampaignFlowService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignFlowService(initContainer.httpClient, container.loginService);
});
