import { expect, test } from '@playwright/test';
import { ACCOUNT_HOST, ACCOUNT_TOKEN, ACCOUNT_URL, adminApi, adminLogin, expectFakeRequest, resetFake } from '../helpers.js';

test.describe('connection wizard', () => {
    test.beforeEach(async () => {
        await resetFake();
        const api = await adminApi();
        const connections = await api.post('/api/search/activecampaign-connection', { limit: 50 });
        for (const connection of connections.data) {
            await api.delete(`/api/activecampaign-connection/${connection.id}`);
        }
        await api.dispose();
    });

    test('tests the credentials and saves the connection', async ({ page }) => {
        await adminLogin(page);
        await page.goto('/admin#/mvx/active/campaign/connection/create');

        await page.getByLabel('Name', { exact: true }).fill('E2E shop');
        await page.getByLabel('API URL').fill(ACCOUNT_URL);
        await page.getByLabel('API key').fill(ACCOUNT_TOKEN);
        await page.getByRole('button', { name: 'Test connection' }).click();

        await expect(page.getByText(`Connected to Account ${ACCOUNT_HOST}.`)).toBeVisible();
        await expectFakeRequest((request) => request.path === 'users/me' && request.token === ACCOUNT_TOKEN, 'credentials test');

        await page.getByRole('button', { name: 'Save' }).click();
        await expect(page).toHaveURL(/connection\/detail\/[0-9a-f]{32}/);

        const api = await adminApi();
        const connections = await api.post('/api/search/activecampaign-connection', { limit: 5 });
        await api.dispose();
        expect(connections.data.map((connection) => connection.name)).toEqual(['E2E shop']);
    });

    test('shows an error for a rejected API key', async ({ page }) => {
        await adminLogin(page);
        await page.goto('/admin#/mvx/active/campaign/connection/create');

        await page.getByLabel('API URL').fill(ACCOUNT_URL);
        await page.getByLabel('API key').fill('wrong-token');
        await page.getByRole('button', { name: 'Test connection' }).click();

        await expect(page.getByText('ActiveCampaign rejected the API key.', { exact: false })).toBeVisible();
    });
});
