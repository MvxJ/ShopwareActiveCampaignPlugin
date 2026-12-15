import { expect, test } from '@playwright/test';
import { TRACKING_ACCOUNT_ID, adminApi, createConnection, fakeState, resetFake, stubActiveCampaignScripts, storefrontSalesChannelId } from '../helpers.js';

const uuid = () => crypto.randomUUID().replaceAll('-', '');
const EUR = 'b7d2554b0ce847cd82f3ac9bd1c0dfca';

test.describe('Product alerts', () => {
    let api;
    let connectionId;
    let productId;

    const saveSettings = (values) => api.put(`/api/_action/mvx-active-campaign/product-alerts/${connectionId}/settings`, { listId: 1, settleMinutes: 0, contactGapMinutes: 0, ...values });

    test.beforeAll(async () => {
        await resetFake();
        api = await adminApi();
        ({ id: connectionId } = await createConnection(api, {
            name: 'E2E alerts',
            doubleOptInMode: 'none',
            trackingAccountId: TRACKING_ACCOUNT_ID,
            eventKey: 'e2e-event-key-0123456789abcdef0123456789',
            moduleToggles: { contacts: true, productAlerts: true },
        }));
        const tax = await api.post('/api/search/tax', { limit: 1 });
        productId = uuid();
        await api.post('/api/_action/sync', [{
            action: 'upsert',
            entity: 'product',
            payload: [{
                id: productId,
                name: 'E2E alert shirt',
                productNumber: `E2E-ALERT-${productId.slice(0, 8)}`,
                stock: 0,
                isCloseout: true,
                active: true,
                taxId: tax.data[0].id,
                price: [{ currencyId: EUR, gross: 49.99, net: 42.01, linked: false }],
                visibilities: [{ salesChannelId: await storefrontSalesChannelId(api), visibility: 30 }],
            }],
        }]);
    });

    test.afterAll(async () => {
        await api.dispose();
    });

    test('a guest asks to be notified and gets back_in_stock when the stock returns', async ({ page }) => {
        await saveSettings({ doubleOptIn: 'never' });
        await stubActiveCampaignScripts(page);
        const email = `alert-${Date.now()}@example.com`;

        await page.goto(`/detail/${productId}`);
        await page.getByRole('textbox', { name: 'Your e-mail address' }).fill(email);
        await page.getByRole('button', { name: 'Notify me' }).click();
        await expect(page.getByText('Done! We will send you an e-mail.')).toBeVisible();

        await api.patch(`/api/product/${productId}`, { stock: 5 });
        await expect
            .poll(async () => (await fakeState()).trackedEvents.some((event) => event.event === 'back_in_stock' && (event.visit ?? '').includes(email)), {
                message: 'the event reaches ActiveCampaign',
                timeout: 60_000,
            })
            .toBe(true);
        await api.patch(`/api/product/${productId}`, { stock: 0 });
    });

    test('a guest confirms by e-mail first', async ({ page }) => {
        await saveSettings({ doubleOptIn: 'guests' });
        await stubActiveCampaignScripts(page);

        await page.goto(`/detail/${productId}`);
        await page.getByRole('textbox', { name: 'Your e-mail address' }).fill(`doi-${Date.now()}@example.com`);
        await page.getByRole('button', { name: 'Notify me' }).click();
        await expect(page.getByText(/please confirm the alert/)).toBeVisible();
    });
});
