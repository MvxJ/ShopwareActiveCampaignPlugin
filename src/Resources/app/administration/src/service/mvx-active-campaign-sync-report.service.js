const { ApiService } = Shopware.Classes;

class MvxActiveCampaignSyncReportService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignSyncReportService';
    }

    /**
     * Rows per status and failed rows of a connection.
     */
    getReport(connectionId, { remoteType = 'contact', page = 1, limit = 10 } = {}) {
        return this.httpClient
            .get(`_action/${this.getApiBasePath()}/sync-report/${connectionId}`, {
                params: { remoteType, page, limit },
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * Queues every failed record of the connection again.
     */
    retry(connectionId) {
        return this.httpClient
            .post(`_action/${this.getApiBasePath()}/sync-report/${connectionId}/retry`, {}, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }
}

Shopware.Service().register('mvxActiveCampaignSyncReportService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignSyncReportService(initContainer.httpClient, container.loginService);
});
