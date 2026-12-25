// Category G (admin): every admin Filament resource/page as Super Admin.
import { test, expect, captureConsoleAndNetwork, screenshotAndLog } from './helpers.js';

test.use({ storageState: 'audit/e2e/.auth/admin.json' });

const PAGES = [
    'administrators', 'agent-applications', 'agent-settlements', 'agents', 'analytics',
    'app-settings', 'attributes', 'audit-logs', 'blog-posts', 'brands', 'categories', 'cities',
    'collections', 'commission-rules', 'conversations', 'countries', 'currencies', 'customers',
    'delivery-partners', 'disclaimers', 'email-templates', 'exchange-rates', 'hero-slides',
    'languages', 'legal-pages', 'live-location-tracking', 'mail-settings', 'orders',
    'payment-gateways', 'payments', 'pickup-stations', 'product-questions', 'product-reviews',
    'product-spotlights', 'products', 'push-settings', 'roles', 'send-admin-message', 'settings',
    'shipping-carriers', 'shipping-classes', 'shipping-zones', 'sms-settings', 'states',
    'stock-transfers', 'stores', 'tax-classes', 'tax-rates', 'translation-manager-page',
    'vendor-applications', 'vendor-orders', 'vendor-subscription-plans', 'vendors', 'warehouses',
    'withdrawals',
];

for (const slug of PAGES) {
    test(`admin: ${slug}`, async ({ page }, testInfo) => {
        const capture = captureConsoleAndNetwork(page);
        const response = await page.goto(`/admin/${slug}`);
        await page.waitForTimeout(400);
        await screenshotAndLog(page, capture, `G-admin-${slug}-${testInfo.project.name}`);
        expect(response?.status(), `/admin/${slug} returned ${response?.status()}`).toBeLessThan(400);
    });
}
