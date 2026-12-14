const { ApiService } = Shopware.Classes;

class MvxActiveCampaignReindexService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignReindexService';
    }

    /**
     * Starts a full synchronisation on the message queue. No types means all.
     *
     * @param {string[]} types contact, order, product
     */
    reindex(types = [], connectionId = null) {
        return this.httpClient
            .post(`_action/${this.getApiBasePath()}/reindex`, connectionId ? { types, connectionId } : { types }, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }
}

Shopware.Service().register('mvxActiveCampaignReindexService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignReindexService(initContainer.httpClient, container.loginService);
});
