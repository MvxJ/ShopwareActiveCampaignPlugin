const { ApiService } = Shopware.Classes;

/**
 * Data of the Rule Builder condition components: connections with the ruleBuilder module, cached
 * lists and contact scores of a connection, and the refresh of that cache.
 */
class MvxActiveCampaignRuleService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignRuleService';
        this.cache = {};
    }

    path(suffix) {
        return `_action/${this.getApiBasePath()}/rule/${suffix}`;
    }

    connections() {
        this.cache.connections ??= this.httpClient
            .get(this.path('connections'), { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response))
            .catch((error) => {
                delete this.cache.connections;
                throw error;
            });

        return this.cache.connections;
    }

    options(connectionId) {
        const key = `options-${connectionId}`;
        this.cache[key] ??= this.httpClient
            .get(this.path(`${connectionId}/options`), { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response))
            .catch((error) => {
                delete this.cache[key];
                throw error;
            });

        return this.cache[key];
    }

    refresh(connectionId) {
        const key = `options-${connectionId}`;
        this.cache[key] = this.httpClient
            .post(this.path(`${connectionId}/refresh`), {}, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response))
            .catch((error) => {
                delete this.cache[key];
                throw error;
            });

        return this.cache[key];
    }
}

Shopware.Service().register('mvxActiveCampaignRuleService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignRuleService(initContainer.httpClient, container.loginService);
});
