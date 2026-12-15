const { ApiService } = Shopware.Classes;

/**
 * Product alerts of a connection: status with settings, fields and lists, save the settings, create
 * the SW_ALERT_* fields, the alert list with filters and cancelling an alert.
 */
class MvxActiveCampaignProductAlertService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignProductAlertService';
    }

    path(connectionId, suffix = '') {
        return `_action/${this.getApiBasePath()}/product-alerts/${connectionId}${suffix ? `/${suffix}` : ''}`;
    }

    status(connectionId) {
        return this.httpClient.get(this.path(connectionId), { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    saveSettings(connectionId, settings) {
        return this.httpClient.put(this.path(connectionId, 'settings'), settings, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    createFields(connectionId) {
        return this.httpClient.post(this.path(connectionId, 'fields'), {}, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    alerts(connectionId, params = {}) {
        return this.httpClient.get(this.path(connectionId, 'alerts'), { headers: this.getBasicHeaders(), params })
            .then((response) => ApiService.handleResponse(response));
    }

    cancel(connectionId, alertId) {
        return this.httpClient.post(this.path(connectionId, `alerts/${alertId}/cancel`), {}, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }
}

Shopware.Service().register('mvxActiveCampaignProductAlertService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignProductAlertService(initContainer.httpClient, container.loginService);
});
