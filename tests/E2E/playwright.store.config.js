import { defineConfig, devices } from '@playwright/test';

const shopUrl = process.env.E2E_SHOP_URL ?? `http://localhost:${process.env.HTTP_PORT ?? 8167}`;

// Shopware Store screenshots (npm run screenshots) against the E2E shop of bin/e2e-up.sh. Not part of CI.
export default defineConfig({
    testDir: './store',
    timeout: 300_000,
    expect: { timeout: 20_000 },
    workers: 1,
    reporter: [['list']],
    globalSetup: './global-setup.js',
    use: {
        ...devices['Desktop Chrome'],
        baseURL: shopUrl,
        locale: 'en-GB',
        viewport: { width: 1920, height: 1080 },
        deviceScaleFactor: 1,
    },
});
