const { ApiService } = Shopware.Classes;

/**
 * Administration module API: dashboard, reports, sync records, resync runs and the customer and order data.
 */
class MvxActiveCampaignAdminService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignAdminService';
    }

    get(path, params = {}) {
        return this.httpClient
            .get(`_action/${this.getApiBasePath()}/${path}`, { params, headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    post(path, body = {}) {
        return this.httpClient
            .post(`_action/${this.getApiBasePath()}/${path}`, body, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    getPrivacyOverview(customerId) {
        return this.get('privacy/overview', { customerId });
    }

    exportPrivacyData(customerId, remote = true) {
        return this.get('privacy/export', { customerId, remote: remote ? 1 : 0 });
    }

    erasePrivacyData(customerId, mode) {
        return this.post('privacy/erase', { customerId, mode });
    }

    getDashboard() {
        return this.get('dashboard');
    }

    getReportSummary(connectionId) {
        return this.get(`report/${connectionId}/summary`);
    }

    getReport(connectionId, kind, { from = null, to = null } = {}) {
        return this.get(`report/${connectionId}/${kind}`, from && to ? { from, to } : {});
    }

    getReportEcommerce(connectionId, { from, to }) {
        return this.get(`report/${connectionId}/ecommerce`, { from, to });
    }

    getReportWidget() {
        return this.get('report/widget');
    }

    refreshReport(connectionId) {
        return this.post(`report/${connectionId}/refresh`);
    }

    getSyncState(id) {
        return this.get(`sync-state/${id}`);
    }

    retrySyncStates(ids) {
        return this.post('sync-state/retry', { ids });
    }

    resetSyncStates(ids) {
        return this.post('sync-state/reset', { ids });
    }

    startResync(connectionId, { salesChannelId = null, types = [], force = false } = {}) {
        return this.post('resync', { connectionId, salesChannelId, types, force });
    }

    getResyncRuns(connectionId) {
        return this.get(`resync/${connectionId}`);
    }

    retryFailed(connectionId) {
        return this.post(`sync-report/${connectionId}/retry`);
    }

    getCustomer(customerId) {
        return this.get(`customer/${customerId}`);
    }

    syncCustomer(customerId) {
        return this.post(`customer/${customerId}/sync`);
    }

    getOrder(orderId) {
        return this.get(`order/${orderId}`);
    }

    syncOrder(orderId) {
        return this.post(`order/${orderId}/sync`);
    }
}

Shopware.Service().register('mvxActiveCampaignAdminService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignAdminService(initContainer.httpClient, container.loginService);
});
