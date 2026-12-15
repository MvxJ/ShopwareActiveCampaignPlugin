import { expect, test } from '@playwright/test';
import { adminApi, adminLogin, fakeState, resetFake, storefrontSalesChannelId, stubActiveCampaignScripts } from '../helpers.js';

const MODULES = ['contacts', 'deepData', 'productCatalog', 'abandonedCart', 'crm', 'customObjects', 'webhooks',
    'cmsForms', 'flowBuilder', 'ruleBuilder', 'siteTracking', 'eventTracking'];

/**
 * Shopware Store review: the plugin installed and activated but not configured (no connection,
 * default configuration) must not break the storefront, the checkout or the administration, and
 * must not contact ActiveCampaign.
 */
test.describe('installed but not configured', () => {
    let productId;

    test.beforeAll(async () => {
        await resetFake();
        const api = await adminApi();
        const connections = await api.post('/api/search/activecampaign-connection', { limit: 50 });
        for (const connection of connections.data) {
            await api.delete(`/api/activecampaign-connection/${connection.id}`);
        }
        // null removes the value: back to the defaults of config.xml
        await api.post('/api/_action/system-config/batch', {
            null: Object.fromEntries(MODULES.map((module) => [`MvxActiveCampaign.config.${module}`, null])),
        });
        const products = await api.post('/api/search/product', {
            limit: 1,
            filter: [
                { type: 'equals', field: 'active', value: true },
                { type: 'equals', field: 'childCount', value: 0 },
                { type: 'range', field: 'stock', parameters: { gt: 10 } },
                { type: 'equals', field: 'visibilities.salesChannelId', value: await storefrontSalesChannelId(api) },
            ],
        });
        productId = products.data[0].id;
        // Let the worker finish the messages of earlier tests before the fake starts counting
        await expect.poll(async () => {
            const { queues } = await api.get('/api/_action/mvx-active-campaign/dashboard');

            return (queues.activecampaign ?? 0) + (queues.activecampaign_bulk ?? 0);
        }, { timeout: 90_000 }).toBe(0);
        // ... including a message the worker is still handling: wait until the fake gets no more requests
        let seen = -1;
        await expect.poll(async () => {
            const count = (await fakeState()).requests.length;
            const quiet = count === seen;
            seen = count;

            return quiet;
        }, { timeout: 90_000, intervals: [5_000] }).toBe(true);
        await api.dispose();
        await resetFake();
    });

    // The pages of this test are in the HTTP cache without the plugin's tracking markup.
    test.afterAll(async () => {
        const api = await adminApi();
        await api.delete('/api/_action/cache');
        await api.dispose();
    });

    /** Records every server error of the shop. */
    function serverErrors(page) {
        const errors = [];
        page.on('response', (response) => {
            if (response.status() >= 500) {
                errors.push(`${response.status()} ${response.url()}`);
            }
        });

        return errors;
    }

    test('storefront, registration and checkout work and nothing reaches ActiveCampaign', async ({ page }) => {
        const scripts = await stubActiveCampaignScripts(page);
        const errors = serverErrors(page);

        await page.goto('/');
        await page.getByRole('button', { name: /Accept all|Only technically required/ }).first().click().catch(() => {});

        await page.goto('/account/login');
        const form = page.locator('form.register-form');
        await form.getByRole('textbox', { name: 'First name' }).fill('Blank');
        await form.getByRole('textbox', { name: 'Last name' }).fill('Install');
        await form.getByRole('textbox', { name: 'Email address' }).fill(`blank-${Date.now()}@example.com`);
        await form.getByRole('textbox', { name: 'Password' }).fill('shopware-e2e');
        await form.getByRole('textbox', { name: 'Street address' }).fill('Main street 1');
        await form.getByRole('textbox', { name: 'Postal code' }).fill('12345');
        await form.getByRole('textbox', { name: 'City' }).fill('Berlin');
        await form.getByRole('combobox', { name: 'Country' }).selectOption({ label: 'Germany' });
        await form.getByRole('button', { name: 'Register' }).click();
        await expect(page).toHaveURL(/\/account$/);

        await page.goto(`/detail/${productId}`);
        await page.locator('.btn-buy').first().click();
        await expect(page.locator('.offcanvas-cart, .cart-offcanvas').first()).toBeVisible();

        await page.goto('/checkout/confirm');
        await page.locator('#tos').check({ force: true });
        await page.locator('#confirmFormSubmit').click();
        await expect(page).toHaveURL(/\/checkout\/finish/);

        expect(errors, 'no server error').toEqual([]);
        expect(scripts, 'no ActiveCampaign script').toEqual([]);
        expect(await page.locator('[data-mvx-active-campaign-tracking]').count()).toBe(0);
    });

    test('administration pages of the plugin load without a connection', async ({ page }) => {
        const errors = serverErrors(page);
        await adminLogin(page);

        for (const route of ['dashboard', 'connection', 'reports', 'sync-records', 'log', 'maintenance']) {
            await page.goto(`/admin#/mvx/active/campaign/${route}`);
            await expect(page.locator('.sw-page__main-content, .mt-page__main-content, .sw-page').first()).toBeVisible();
            await expect(page.locator('.sw-loader, .mt-loader')).toHaveCount(0);
            await expect(page.getByText('The data could not be loaded.')).toHaveCount(0);
        }

        expect(errors, 'no server error').toEqual([]);
        const state = await fakeState();
        expect(state.requests, 'no request to ActiveCampaign').toEqual([]);
    });
});
