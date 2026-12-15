const { ApiService } = Shopware.Classes;

/**
 * Coupon campaigns of a connection: list with pool statistics, options of the edit modal, create,
 * change, delete, refill now, create the ActiveCampaign field and the URL for automations.
 */
class MvxActiveCampaignCouponService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'mvx-active-campaign') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'mvxActiveCampaignCouponService';
    }

    path(connectionId, suffix = '') {
        return `_action/${this.getApiBasePath()}/coupons/${connectionId}${suffix ? `/${suffix}` : ''}`;
    }

    request(method, url, data) {
        const headers = { headers: this.getBasicHeaders() };
        const request = ['get', 'delete'].includes(method)
            ? this.httpClient[method](url, headers)
            : this.httpClient[method](url, data || {}, headers);

        return request.then((response) => ApiService.handleResponse(response));
    }

    list(connectionId) {
        return this.request('get', this.path(connectionId));
    }

    options(connectionId) {
        return this.request('get', this.path(connectionId, 'options'));
    }

    create(connectionId, campaign) {
        return this.request('post', this.path(connectionId), campaign);
    }

    update(connectionId, campaignId, campaign) {
        return this.request('patch', this.path(connectionId, campaignId), campaign);
    }

    remove(connectionId, campaignId) {
        return this.request('delete', this.path(connectionId, campaignId));
    }

    refill(connectionId, campaignId) {
        return this.request('post', this.path(connectionId, `${campaignId}/refill`));
    }

    createField(connectionId, campaignId) {
        return this.request('post', this.path(connectionId, `${campaignId}/field`));
    }

    url(connectionId, campaignId) {
        return this.request('get', this.path(connectionId, `${campaignId}/url`));
    }
}

Shopware.Service().register('mvxActiveCampaignCouponService', (container) => {
    const initContainer = Shopware.Application.getContainer('init');

    return new MvxActiveCampaignCouponService(initContainer.httpClient, container.loginService);
});
