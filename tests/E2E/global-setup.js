import { request } from '@playwright/test';
import { fakeUrl, shopUrl } from './helpers.js';

/**
 * Fails fast with a clear message when the E2E shop (bin/e2e-up.sh) is not running.
 */
export default async function globalSetup() {
    const context = await request.newContext();
    for (const url of [`${shopUrl}/admin`, `${fakeUrl}/__fake/state`]) {
        const response = await context.get(url).catch(() => null);
        if (!response || !response.ok()) {
            throw new Error(`${url} is not reachable. Start the shop with bin/e2e-up.sh.`);
        }
    }
    await context.dispose();
}
