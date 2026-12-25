// Category A (customer account): every authenticated customer page.
import { test, expect, captureConsoleAndNetwork, screenshotAndLog } from './helpers.js';

test.use({ storageState: 'audit/e2e/.auth/customer.json' });

const PAGES = [
    ['account-dashboard', '/account'],
    ['account-security', '/account/security'],
    ['account-two-factor', '/two-factor-authentication'],
    ['account-profile-edit', '/account/profile'],
    ['account-addresses', '/account/addresses'],
    ['account-addresses-create', '/account/addresses/create'],
    ['account-wishlist', '/account/wishlist'],
    ['account-compare', '/account/compare'],
    ['account-orders', '/account/orders'],
    ['account-conversations', '/account/conversations'],
    ['account-notifications', '/account/notifications'],
];

for (const [name, path] of PAGES) {
    test(`customer: ${name} (${path})`, async ({ page }, testInfo) => {
        const capture = captureConsoleAndNetwork(page);
        const response = await page.goto(path);
        await screenshotAndLog(page, capture, `A-${name}-${testInfo.project.name}`);
        expect(response?.status(), `${path} returned ${response?.status()}`).toBeLessThan(400);
    });
}
