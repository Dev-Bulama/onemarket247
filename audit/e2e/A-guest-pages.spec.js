// Category D (shopping) + I (general pages): every guest-accessible page.
// Real slugs come from AuditSeeder/DemoCatalogSeeder — see audit/PROGRESS.md.
import { test, expect, captureConsoleAndNetwork, screenshotAndLog } from './helpers.js';

const PAGES = [
    ['home', '/'],
    ['shop', '/shop'],
    ['categories-index', '/categories'],
    ['category-show', '/categories/electronics'],
    ['brands-index', '/brands'],
    ['brand-show', '/brands/aurora'],
    ['collection-show', '/collections/audit-collection'],
    ['search', '/search?q=wireless'],
    ['product-show', '/products/wireless-bluetooth-earbuds-1'],
    ['product-show-zero-stock', '/products/audit-zero-stock-product'],
    ['product-show-variable', '/products/audit-variable-product-sizecolor'],
    ['stores-index', '/stores'],
    ['store-show', '/stores/prime-trading-co'],
    ['cart', '/cart'],
    ['contact', '/contact'],
    ['faq', '/faq'],
    ['terms', '/terms'],
    ['privacy-policy', '/privacy-policy'],
    ['about-us', '/about-us'],
    ['partnership', '/partnership'],
    ['blog-index', '/blog'],
    ['blog-show', '/blog/audit-blog-post'],
    ['track-order', '/track-order'],
    ['login', '/login'],
    ['register', '/register'],
    ['forgot-password', '/forgot-password'],
    ['vendor-register', '/vendor/register'],
    ['vendor-login', '/vendor/login'],
    ['agent-apply', '/agent/apply'],
    ['admin-login', '/admin/login'],
];

for (const [name, path] of PAGES) {
    test(`guest: ${name} (${path})`, async ({ page }, testInfo) => {
        const capture = captureConsoleAndNetwork(page);
        const response = await page.goto(path);
        await screenshotAndLog(page, capture, `D-${name}-${testInfo.project.name}`);
        expect(response?.status(), `${path} returned ${response?.status()}`).toBeLessThan(400);
    });
}
