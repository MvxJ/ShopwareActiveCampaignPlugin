const { ApiService } = Shopware.Classes;

/**
 * CRM routes of a connection: cached pipelines, stages, users, task types and custom fields of
 * deals and accounts, their refresh and the creation of the pipeline "Shopware Orders".
 */
class MvxActiveCampaignCrmService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignCrmService';
    }

    path(connectionId, suffix) {
        return `_action/${this.getApiBasePath()}/crm/${connectionId}/${suffix}`;
    }

    metadata(connectionId) {
        return this.httpClient
            .get(this.path(connectionId, 'metadata'), { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    refresh(connectionId) {
        return this.httpClient
            .post(this.path(connectionId, 'refresh'), {}, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    createPipeline(connectionId) {
        return this.httpClient
            .post(this.path(connectionId, 'create-pipeline'), {}, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }
}

Shopware.Service().register('mvxActiveCampaignCrmService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignCrmService(initContainer.httpClient, container.loginService);
});
