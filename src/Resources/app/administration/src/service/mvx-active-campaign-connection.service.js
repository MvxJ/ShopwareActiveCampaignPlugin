const { ApiService } = Shopware.Classes;

/**
 * Write side of ActiveCampaign connections: credentials can only be set through these actions.
 * Reads use the regular repository of the entity "activecampaign_connection".
 */
class MvxActiveCampaignConnectionService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignConnectionService';
    }

    save(connection) {
        return this.httpClient
            .post(`_action/${this.getApiBasePath()}/connection`, connection, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    test(credentials) {
        return this.httpClient
            .post(`_action/${this.getApiBasePath()}/connection/test`, credentials, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    runTrackingSetup(id) {
        return this.httpClient
            .post(`_action/${this.getApiBasePath()}/connection/${id}/tracking-setup`, {}, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    webhookStatus(id) {
        return this.httpClient
            .get(`_action/${this.getApiBasePath()}/connection/${id}/webhooks`, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    // action: "refresh" or "rotate-token"
    webhookAction(id, action) {
        return this.httpClient
            .post(`_action/${this.getApiBasePath()}/connection/${id}/webhooks/${action}`, {}, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    remove(id, { removeRemoteData = true, force = false } = {}) {
        return this.httpClient
            .delete(`_action/${this.getApiBasePath()}/connection/${id}`, {
                headers: this.getBasicHeaders(),
                data: { removeRemoteData, force },
            })
            .then((response) => ApiService.handleResponse(response));
    }
}

Shopware.Service().register('mvxActiveCampaignConnectionService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignConnectionService(initContainer.httpClient, container.loginService);
});
