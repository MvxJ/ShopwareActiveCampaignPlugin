import { expect, test } from '@playwright/test';
import { adminApi, adminLogin, createConnection, fakeState, resetFake, seedOtherIntegration } from '../helpers.js';

test.describe('migration from another integration', () => {
    let connectionId;

    test.beforeAll(async () => {
        await resetFake();
        await seedOtherIntegration({
            orders: { 'MS-1001': 'old-buyer-1@example.com', 'MS-1002': 'old-buyer-2@example.com' },
            contacts: ['only-in-ac@example.com'],
        });
        const api = await adminApi();
        ({ id: connectionId } = await createConnection(api, { name: 'E2E migration' }));
        await api.dispose();
    });

    test('detect, dry run and report without writing to ActiveCampaign', async ({ page }) => {
        await adminLogin(page);
        await page.goto(`/admin#/mvx/active/campaign/connection/detail/${connectionId}/migration`);

        await expect(page.getByText('Switch the previous integration off')).toBeVisible();
        await page.locator('.mvx-active-campaign-migration__detect').click();
        await expect(page.locator('.mvx-active-campaign-migration__connections')).toContainText('Mothership');
        await expect(page.getByText('Last order date')).toBeVisible();

        await page.locator('.mvx-active-campaign-migration__dry-run').click();
        await expect(page.locator('.mvx-active-campaign-migration__tile--ac_only strong')).toHaveText(/[1-9]/, { timeout: 60000 });
        await expect(page.locator('.mvx-active-campaign-migration__tile--matched')).toBeVisible();
        await expect(page.locator('.mvx-active-campaign-migration__items tbody tr').first()).toBeVisible();
        await expect(page.locator('.mvx-active-campaign-migration__apply')).toBeEnabled();

        const writes = (await fakeState()).requests.filter((request) => request.method !== 'GET' && request.host !== 'trackcmp.net');
        expect(writes.filter((request) => request.method === 'DELETE')).toEqual([]);
        expect(writes.filter((request) => /^(ecomOrders|ecomCustomers|connections|fields)/.test(request.path) && request.method !== 'POST')).toEqual([]);
    });
});
