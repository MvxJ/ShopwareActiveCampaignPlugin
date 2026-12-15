import { expect, test } from '@playwright/test';
import { adminApi, createConnection, expectFakeRequest, resetFake, stubActiveCampaignScripts, storefrontSalesChannelId } from '../helpers.js';

const uuid = () => crypto.randomUUID().replaceAll('-', '');

test.describe('CMS form element', () => {
    let landingPageId;

    test.beforeAll(async () => {
        await resetFake();
        const api = await adminApi();
        const { id: connectionId } = await createConnection(api, { name: 'E2E form', doubleOptInMode: 'none', moduleToggles: { contacts: true, cmsForms: true } });
        const salesChannelId = await storefrontSalesChannelId(api);
        const config = {
            connectionId,
            fields: [
                { target: 'email', label: 'E-mail', required: true },
                { target: 'firstName', label: 'First name', required: true },
            ],
            consent: true,
            title: 'Newsletter',
        };
        const cmsPageId = uuid();
        landingPageId = uuid();
        await api.post('/api/_action/sync', [
            {
                action: 'upsert',
                entity: 'cms_page',
                payload: [{
                    id: cmsPageId,
                    name: 'E2E form',
                    type: 'landingpage',
                    sections: [{
                        position: 0,
                        type: 'default',
                        blocks: [{
                            position: 0,
                            type: 'mvx-ac-form',
                            sectionPosition: 'main',
                            slots: [{
                                type: 'mvx-ac-form',
                                slot: 'content',
                                config: Object.fromEntries(Object.entries(config).map(([key, value]) => [key, { source: 'static', value }])),
                            }],
                        }],
                    }],
                }],
            },
            {
                action: 'upsert',
                entity: 'landing_page',
                payload: [{ id: landingPageId, name: 'E2E form', url: `e2e-form-${landingPageId}`, active: true, cmsPageId, salesChannels: [{ id: salesChannelId }] }],
            },
        ]);
        await api.dispose();
    });

    test('a sign-up reaches ActiveCampaign', async ({ page }) => {
        await stubActiveCampaignScripts(page);
        const email = `form-${Date.now()}@example.com`;
        await page.goto(`/landingPage/${landingPageId}`);

        await page.getByRole('textbox', { name: 'E-mail' }).fill(email);
        await page.getByRole('textbox', { name: 'First name' }).fill('Form');
        await page.getByRole('button', { name: 'Subscribe' }).click();
        await expect(page.getByText('Please confirm your consent.')).toBeVisible();

        await page.getByRole('checkbox', { name: 'I agree to receive marketing' }).check();
        await page.getByRole('button', { name: 'Subscribe' }).click();
        await expect(page.getByText(/Thank you/)).toBeVisible();

        await expectFakeRequest((request) => (request.body ?? '').includes(email), 'the contact is sent to ActiveCampaign');
    });
});
