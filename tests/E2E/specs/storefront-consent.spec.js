import { expect, test } from '@playwright/test';
import { TRACKING_ACCOUNT_ID, adminApi, createConnection, resetFake, stubActiveCampaignScripts } from '../helpers.js';

test.describe('site tracking consent', () => {
    test.beforeAll(async () => {
        await resetFake();
        const api = await adminApi();
        // Shows "Accept all" in the cookie bar
        await api.post('/api/_action/system-config/batch', { null: { 'core.basicInformation.acceptAllCookies': true } });
        await createConnection(api, {
            name: 'E2E tracking',
            trackingAccountId: TRACKING_ACCOUNT_ID,
            moduleToggles: { contacts: true, siteTracking: true, eventTracking: true },
        });
        await api.dispose();
    });

    test('nothing loads before consent; accepting starts tracking and a revoke removes the cookies', async ({ page, context }) => {
        const scripts = await stubActiveCampaignScripts(page);
        const beacons = [];
        page.on('request', (request) => {
            if (request.url().includes('/mvx-active-campaign/tracking/')) {
                beacons.push(request.url());
            }
        });

        await page.goto('/');
        await expect(page.locator('[data-mvx-active-campaign-tracking]')).toHaveCount(1);
        await page.waitForLoadState('networkidle');
        expect(scripts, 'no ActiveCampaign script before consent').toEqual([]);
        expect(beacons, 'no tracking request before consent').toEqual([]);
        expect(await page.evaluate(() => typeof window.pgo)).toBe('undefined');

        await page.getByRole('button', { name: 'Accept all' }).click();
        await expect.poll(() => scripts.some((url) => url.startsWith('https://prism.app-us1.com/'))).toBe(true);
        expect(beacons.length).toBeGreaterThan(0);
        const queue = await page.evaluate(() => (window.pgo.q || []).map((call) => Array.from(call)));
        expect(queue).toContainEqual(['setAccount', TRACKING_ACCOUNT_ID]);

        // Cookies the ActiveCampaign script would set; a revoke (here from a CMP) must remove them.
        await context.addCookies([
            { name: `prism_${TRACKING_ACCOUNT_ID}`, value: 'visitor', domain: 'localhost', path: '/' },
            { name: 'ac_enable_tracking', value: '1', domain: 'localhost', path: '/' },
        ]);
        await page.evaluate(() => window.dispatchEvent(new CustomEvent('mvx-active-campaign:consent', { detail: { granted: false } })));

        await expect.poll(async () => (await context.cookies()).map((cookie) => cookie.name))
            .not.toContain(`prism_${TRACKING_ACCOUNT_ID}`);
        expect((await context.cookies()).map((cookie) => cookie.name)).not.toContain('ac_enable_tracking');
        const calls = await page.evaluate(() => (window.pgo.q || []).map((call) => Array.from(call)));
        expect(calls).toContainEqual(['setTrackByDefault', false]);
    });
});
