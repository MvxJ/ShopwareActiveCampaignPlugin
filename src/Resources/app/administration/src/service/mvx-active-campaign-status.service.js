const { ApiService } = Shopware.Classes;

class MvxActiveCampaignStatusService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignStatusService';
    }

    getStatus() {
        return this.httpClient
            .get(`_action/${this.getApiBasePath()}/status`, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }
}

Shopware.Service().register('mvxActiveCampaignStatusService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignStatusService(initContainer.httpClient, container.loginService);
});
