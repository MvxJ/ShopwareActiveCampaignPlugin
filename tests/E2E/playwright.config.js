import { defineConfig, devices } from '@playwright/test';

const shopUrl = process.env.E2E_SHOP_URL ?? `http://localhost:${process.env.HTTP_PORT ?? 8167}`;

export default defineConfig({
    testDir: './specs',
    timeout: 60_000,
    expect: { timeout: 15_000 },
    // The specs share one shop and one fake ActiveCampaign: run them one after another.
    workers: 1,
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }], ['github']] : [['list']],
    globalSetup: './global-setup.js',
    use: {
        ...devices['Desktop Chrome'],
        baseURL: shopUrl,
        locale: 'en-GB',
        trace: 'retain-on-failure',
        video: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
});
