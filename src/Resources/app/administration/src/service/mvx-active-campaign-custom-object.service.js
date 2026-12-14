const { ApiService } = Shopware.Classes;

/**
 * Custom object routes of a connection: plan availability, types and schema states, and the
 * creation or upgrade of the schemas.
 */
class MvxActiveCampaignCustomObjectService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignCustomObjectService';
    }

    path(connectionId, suffix = '') {
        return `_action/${this.getApiBasePath()}/connection/${connectionId}/custom-objects${suffix}`;
    }

    status(connectionId) {
        return this.httpClient
            .get(this.path(connectionId), { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    provision(connectionId) {
        return this.httpClient
            .post(this.path(connectionId, '/provision'), {}, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }
}

Shopware.Service().register('mvxActiveCampaignCustomObjectService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignCustomObjectService(initContainer.httpClient, container.loginService);
});
