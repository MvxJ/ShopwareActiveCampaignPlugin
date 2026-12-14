const { ApiService } = Shopware.Classes;

/**
 * Field mapping routes of a connection: sources, cached ActiveCampaign fields, field and option
 * creation, default mappings, payload preview and the resync prompt.
 */
class MvxActiveCampaignFieldMappingService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignFieldMappingService';
    }

    path(connectionId, suffix) {
        return `_action/${this.getApiBasePath()}/field-mapping/${connectionId}/${suffix}`;
    }

    get(connectionId, suffix) {
        return this.httpClient
            .get(this.path(connectionId, suffix), { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    post(connectionId, suffix, body = {}) {
        return this.httpClient
            .post(this.path(connectionId, suffix), body, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    getSources(connectionId) {
        return this.get(connectionId, 'sources');
    }

    getFields(connectionId) {
        return this.get(connectionId, 'fields');
    }

    refreshFields(connectionId) {
        return this.post(connectionId, 'fields/refresh');
    }

    /**
     * @param {{title: string, type: string, perstag?: string, options?: {value: string, label: string}[], listIds?: number[]}} field
     */
    createField(connectionId, field) {
        return this.post(connectionId, 'fields', field);
    }

    syncOptions(connectionId, fieldId, sourcePath) {
        return this.post(connectionId, `fields/${fieldId}/options/sync`, { sourcePath });
    }

    createDefaults(connectionId) {
        return this.post(connectionId, 'defaults');
    }

    preview(connectionId, { customerId = null, newsletterRecipientId = null }) {
        return this.post(connectionId, 'preview', customerId ? { customerId } : { newsletterRecipientId });
    }

    resync(connectionId, dismiss = false) {
        return this.post(connectionId, 'resync', { dismiss });
    }
}

Shopware.Service().register('mvxActiveCampaignFieldMappingService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignFieldMappingService(initContainer.httpClient, container.loginService);
});
