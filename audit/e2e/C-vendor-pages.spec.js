// Category C (vendor operations): every vendor Filament resource/page.
import { test, expect, captureConsoleAndNetwork, screenshotAndLog } from './helpers.js';

test.use({ storageState: 'audit/e2e/.auth/vendor.json' });

const PAGES = [
    '', 'analytics', 'conversations', 'coupons', 'earnings', 'inventory', 'products',
    'shipments', 'store-settings', 'store-staff', 'subscription', 'vendor-documents',
    'vendor-orders', 'withdrawals',
];

for (const slug of PAGES) {
    test(`vendor: ${slug || 'dashboard'}`, async ({ page }, testInfo) => {
        const capture = captureConsoleAndNetwork(page);
        const response = await page.goto(`/vendor/${slug}`);
        await page.waitForTimeout(400);
        await screenshotAndLog(page, capture, `C-vendor-${(slug || 'dashboard').replace('/', '-')}-${testInfo.project.name}`);
        expect(response?.status(), `/vendor/${slug} returned ${response?.status()}`).toBeLessThan(400);
    });
}
