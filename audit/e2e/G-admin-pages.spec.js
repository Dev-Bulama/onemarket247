// Category G (admin): every admin Filament resource/page as Super Admin.
import { test, expect, captureConsoleAndNetwork, screenshotAndLog } from './helpers.js';

// This sandbox's network policy blocks these hosts outright (see
// helpers.js's own BLOCKED_HOSTS comment) — console/network noise from
// them is expected and not a real page error. OpenStreetMap's tile
// servers are blocked the same way but aren't page.route()-aborted
// (BUG-008's live-location-tracking map legitimately needs to try them).
const EXPECTED_NOISE = /cdnjs\.cloudflare\.com|fonts\.bunny\.net|picsum\.photos|ui-avatars\.com|tile\.openstreetmap\.org|ERR_FAILED|ERR_TUNNEL_CONNECTION_FAILED/;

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

        const unexpectedErrors = capture.consoleErrors.filter((e) => ! EXPECTED_NOISE.test(e));
        expect(unexpectedErrors, `/admin/${slug} had unexpected console errors`).toEqual([]);
    });
}
