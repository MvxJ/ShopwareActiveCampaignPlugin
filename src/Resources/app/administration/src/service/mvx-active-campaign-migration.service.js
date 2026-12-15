const { ApiService } = Shopware.Classes;

/**
 * Migration from another integration: detection, dry run, report lines and export, apply, resume
 * and the runs of a connection.
 */
class MvxActiveCampaignMigrationService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignMigrationService';
    }

    path(connectionId, suffix) {
        return `_action/${this.getApiBasePath()}/migration/${connectionId}/${suffix}`;
    }

    detect(connectionId) {
        return this.httpClient.post(this.path(connectionId, 'detect'), {}, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    dryRun(connectionId, body) {
        return this.httpClient.post(this.path(connectionId, 'dry-run'), body, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    apply(connectionId, runId, startSync) {
        return this.httpClient.post(this.path(connectionId, `runs/${runId}/apply`), { confirm: true, startSync }, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    resume(connectionId, runId) {
        return this.httpClient.post(this.path(connectionId, `runs/${runId}/resume`), {}, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    runs(connectionId) {
        return this.httpClient.get(this.path(connectionId, 'runs'), { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    run(connectionId, runId) {
        return this.httpClient.get(this.path(connectionId, `runs/${runId}`), { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    items(connectionId, runId, params = {}) {
        return this.httpClient.get(this.path(connectionId, `runs/${runId}/items`), { headers: this.getBasicHeaders(), params })
            .then((response) => ApiService.handleResponse(response));
    }

    download(connectionId, runId, format) {
        return this.httpClient.get(this.path(connectionId, `runs/${runId}/export.${format}`), { headers: this.getBasicHeaders(), responseType: 'blob' })
            .then((response) => response.data);
    }
}

Shopware.Service().register('mvxActiveCampaignMigrationService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignMigrationService(initContainer.httpClient, container.loginService);
});
