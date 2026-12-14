const { ApiService } = Shopware.Classes;

/**
 * Tag routes of a connection: ActiveCampaign tags (list, create), the condition check of rules
 * and the re-check prompt.
 */
class MvxActiveCampaignTagService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignTagService';
    }

    path(connectionId, suffix = '') {
        return `_action/${this.getApiBasePath()}/tags/${connectionId}${suffix ? `/${suffix}` : ''}`;
    }

    list(connectionId, { search = '', page = 1 } = {}) {
        return this.httpClient
            .get(this.path(connectionId), { params: { search, page }, headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    create(connectionId, name) {
        return this.httpClient
            .post(this.path(connectionId), { name }, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    ruleCheck(connectionId, ruleIds) {
        return this.httpClient
            .post(this.path(connectionId, 'rule-check'), { ruleIds }, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    recheck(connectionId, dismiss = false) {
        return this.httpClient
            .post(this.path(connectionId, 'recheck'), { dismiss }, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }
}

Shopware.Service().register('mvxActiveCampaignTagService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignTagService(initContainer.httpClient, container.loginService);
});
