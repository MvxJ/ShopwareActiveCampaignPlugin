import { expect, request } from '@playwright/test';

export const shopUrl = process.env.E2E_SHOP_URL ?? `http://localhost:${process.env.HTTP_PORT ?? 8167}`;
export const fakeUrl = process.env.E2E_FAKE_AC_URL ?? `http://localhost:${process.env.FAKE_AC_PORT ?? 8168}`;

// Host names must look like ActiveCampaign accounts: the support plugin sends exactly those to the fake.
export const ACCOUNT_HOST = 'e2e.api-us1.com';
export const ACCOUNT_URL = `https://${ACCOUNT_HOST}`;
export const ACCOUNT_TOKEN = 'e2e-token-0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';
export const TRACKING_ACCOUNT_ID = '650012345';

/**
 * Forgets everything the fake ActiveCampaign knows and registers the E2E account.
 */
export async function resetFake() {
    const context = await request.newContext();
    const response = await context.post(`${fakeUrl}/__fake/reset`, { data: { accounts: { [ACCOUNT_HOST]: ACCOUNT_TOKEN } } });
    expect(response.ok()).toBeTruthy();
    await context.dispose();
}

/**
 * Puts the data of another integration (Mothership) into the fake: its DeepData connection with
 * customers and orders (order number => e-mail), contacts and three of its fields.
 */
export async function seedOtherIntegration(data) {
    const context = await request.newContext();
    const response = await context.post(`${fakeUrl}/__fake/seed-other-integration`, { data });
    expect(response.ok()).toBeTruthy();
    await context.dispose();
}

/**
 * Public state of the fake: requests, contacts, tags, contactTags, trackedEvents, ...
 */
export async function fakeState() {
    const context = await request.newContext();
    const response = await context.get(`${fakeUrl}/__fake/state`);
    const state = await response.json();
    await context.dispose();

    return state;
}

/**
 * Admin API client (admin / shopware, the dockware default).
 */
export async function adminApi() {
    const context = await request.newContext({ baseURL: shopUrl });
    const token = await context.post('/api/oauth/token', {
        data: { grant_type: 'password', client_id: 'administration', username: 'admin', password: 'shopware', scopes: 'write' },
    });
    expect(token.ok(), await token.text()).toBeTruthy();
    const { access_token: accessToken } = await token.json();

    const call = async (method, url, data) => {
        const response = await context.fetch(url, {
            method,
            data,
            headers: { Authorization: `Bearer ${accessToken}`, Accept: 'application/json' },
        });
        const text = await response.text();
        expect(response.ok(), `${method} ${url}: ${response.status()} ${text}`).toBeTruthy();

        return text === '' ? null : JSON.parse(text);
    };

    return {
        get: (url) => call('GET', url),
        post: (url, data) => call('POST', url, data),
        patch: (url, data) => call('PATCH', url, data),
        put: (url, data) => call('PUT', url, data),
        delete: (url) => call('DELETE', url),
        dispose: () => context.dispose(),
    };
}

/**
 * Id of the storefront sales channel of the shop (http://localhost:<port>).
 */
export async function storefrontSalesChannelId(api) {
    const result = await api.post('/api/search/sales-channel-domain', {
        filter: [{ type: 'equals', field: 'url', value: shopUrl }],
        limit: 1,
    });

    return result.data[0].salesChannelId;
}

/**
 * Removes every connection, then creates one for the E2E account assigned to the storefront.
 *
 * @param {Record<string, unknown>} overrides fields of the connection save action
 */
export async function createConnection(api, overrides = {}) {
    const connections = await api.post('/api/search/activecampaign-connection', { limit: 50 });
    for (const connection of connections.data) {
        await api.delete(`/api/activecampaign-connection/${connection.id}`);
    }

    // Every module needs the global switch (plugin configuration) and the connection toggle.
    const modules = Object.keys(overrides.moduleToggles ?? {});
    if (modules.length) {
        await api.post('/api/_action/system-config/batch', {
            null: Object.fromEntries(modules.map((module) => [`MvxActiveCampaign.config.${module}`, true])),
        });
    }

    return api.post('/api/_action/mvx-active-campaign/connection', {
        name: 'E2E',
        apiUrl: ACCOUNT_URL,
        apiKey: ACCOUNT_TOKEN,
        salesChannelIds: [await storefrontSalesChannelId(api)],
        ...overrides,
    });
}

/**
 * Waits until the fake has seen a request that matches.
 *
 * @param {(request: {method: string, host: string, path: string, body: ?string}) => boolean} predicate
 */
export async function expectFakeRequest(predicate, message) {
    await expect
        .poll(async () => (await fakeState()).requests.some(predicate), { message, timeout: 30_000 })
        .toBe(true);
}

/**
 * Logs in to the administration.
 */
export async function adminLogin(page) {
    await page.goto('/admin#/login');
    await page.getByRole('textbox', { name: 'Username' }).fill('admin');
    await page.getByRole('textbox', { name: 'Password' }).fill('shopware');
    await page.getByRole('button', { name: 'Log in' }).click();
    await expect(page.locator('.sw-dashboard-index, .sw-admin-menu').first()).toBeVisible({ timeout: 60_000 });
}

/**
 * Blocks the real ActiveCampaign scripts in the browser and records what the page asked for.
 */
export async function stubActiveCampaignScripts(page) {
    const loaded = [];
    await page.route(/(prism\.app-us1\.com|\.activehosted\.com|trackcmp\.net)/, async (route) => {
        loaded.push(route.request().url());
        await route.fulfill({ status: 200, contentType: 'application/javascript', body: '' });
    });

    return loaded;
}
