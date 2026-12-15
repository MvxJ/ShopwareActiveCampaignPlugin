import { expect, test } from '@playwright/test';
import { adminApi, adminLogin, createConnection, resetFake } from '../helpers.js';

test.describe('administration', () => {
    let connectionId;

    test.beforeAll(async () => {
        await resetFake();
        const api = await adminApi();
        ({ id: connectionId } = await createConnection(api, { name: 'E2E mapping' }));
        await api.dispose();
    });

    test('dashboard shows the connection and its sync counts', async ({ page }) => {
        await adminLogin(page);
        await page.goto('/admin#/mvx/active/campaign/dashboard');

        await expect(page.getByText('E2E mapping')).toBeVisible();
        await expect(page.getByRole('columnheader', { name: 'Synced' }).first()).toBeVisible();
        await expect(page.getByText('The data could not be loaded.')).toHaveCount(0);
    });

    test('list mapping is saved and loaded again', async ({ page }) => {
        await adminLogin(page);
        await page.goto(`/admin#/mvx/active/campaign/connection/detail/${connectionId}/lists`);

        await page.getByRole('button', { name: 'Add row' }).click();
        // List column: a text field while the metadata cache has no lists
        const listId = page.locator('.mvx-active-campaign-lists__table tbody tr td:nth-child(5) input');
        await listId.fill('7');
        await page.getByRole('button', { name: 'Save' }).click();
        await expect(page.getByText('List mapping saved.')).toBeVisible();

        await page.reload();
        await expect(page.locator('.mvx-active-campaign-lists__table tbody tr')).toHaveCount(1);
        await expect(listId).toHaveValue('7');
    });
});
