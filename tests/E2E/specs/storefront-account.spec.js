import { expect, test } from '@playwright/test';
import { adminApi, createConnection, expectFakeRequest, resetFake, stubActiveCampaignScripts } from '../helpers.js';

test.describe('account newsletter topics', () => {
    test.beforeAll(async () => {
        await resetFake();
        const api = await adminApi();
        const { id: connectionId } = await createConnection(api, {
            name: 'E2E preferences',
            doubleOptInMode: 'none',
            moduleToggles: { contacts: true },
        });
        await api.post('/api/activecampaign-list-mapping', {
            connectionId,
            audience: 'customer',
            listId: '12',
            listName: 'Weekly tips',
            requiresConsent: false,
            customerManageable: true,
            position: 1,
            active: true,
        });
        await api.dispose();
    });

    test('a customer subscribes to a topic and the list status reaches ActiveCampaign', async ({ page }) => {
        await stubActiveCampaignScripts(page);
        const email = `account-${Date.now()}@example.com`;

        await page.goto('/account/login');
        await page.getByRole('button', { name: /Accept all|Only technically required/ }).first().click().catch(() => {});
        const form = page.locator('form.register-form');
        await form.getByRole('textbox', { name: 'First name' }).fill('Ann');
        await form.getByRole('textbox', { name: 'Last name' }).fill('Account');
        await form.getByRole('textbox', { name: 'Email address' }).fill(email);
        await form.getByRole('textbox', { name: 'Password' }).fill('shopware-e2e');
        await form.getByRole('textbox', { name: 'Street address' }).fill('Main street 1');
        await form.getByRole('textbox', { name: 'Postal code' }).fill('12345');
        await form.getByRole('textbox', { name: 'City' }).fill('Berlin');
        await form.getByRole('combobox', { name: 'Country' }).selectOption({ label: 'Germany' });
        await form.getByRole('button', { name: 'Register' }).click();
        await expect(page).toHaveURL(/\/account$/);

        await page.goto('/account/mvx-active-campaign/preferences');
        await expect(page.getByRole('heading', { name: 'Newsletter topics' })).toBeVisible();
        await page.getByRole('checkbox', { name: /Weekly tips/ }).check();
        await page.getByRole('button', { name: 'Save' }).click();
        await expect(page.getByRole('checkbox', { name: /Weekly tips/ })).toBeChecked();

        await expectFakeRequest(
            (request) => request.path === 'contactLists' && (request.body ?? '').includes('"list":12') && (request.body ?? '').includes('"status":1'),
            'the list subscription is sent to ActiveCampaign',
        );
    });
});
