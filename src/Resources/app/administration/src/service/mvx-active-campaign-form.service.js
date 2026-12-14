const { ApiService } = Shopware.Classes;

/**
 * Options of the CMS form elements: lists, automations, forms and custom fields of a connection's
 * ActiveCampaign account, the suggested embed host and the submission counts.
 */
class MvxActiveCampaignFormService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignFormService';
        this.cache = {};
    }

    path(connectionId, suffix) {
        return `_action/${this.getApiBasePath()}/forms/${connectionId}/${suffix}`;
    }

    options(connectionId) {
        if (!this.cache[connectionId]) {
            this.cache[connectionId] = this.httpClient
                .get(this.path(connectionId, 'options'), { headers: this.getBasicHeaders() })
                .then((response) => ApiService.handleResponse(response))
                .catch((error) => {
                    delete this.cache[connectionId];
                    throw error;
                });
        }

        return this.cache[connectionId];
    }

    submissions(connectionId) {
        return this.httpClient
            .get(this.path(connectionId, 'submissions'), { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }
}

Shopware.Service().register('mvxActiveCampaignFormService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignFormService(initContainer.httpClient, container.loginService);
});
