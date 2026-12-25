// Category E: shopping cart + checkout flow.
import { test, expect, captureConsoleAndNetwork, screenshotAndLog } from './helpers.js';

test.use({ storageState: 'audit/e2e/.auth/customer.json' });

test('customer can add a product to the cart and reach checkout', async ({ page }, testInfo) => {
    const capture = captureConsoleAndNetwork(page);

    await page.goto('/products/audit-in-stock-product');
    await screenshotAndLog(page, capture, `E-product-page-${testInfo.project.name}`);

    await page.getByRole('button', { name: /add to cart/i }).click();
    await page.waitForTimeout(500);

    await page.goto('/cart');
    await screenshotAndLog(page, capture, `E-cart-${testInfo.project.name}`);
    await expect(page.getByText(/audit in stock product/i)).toBeVisible();

    await page.goto('/checkout');
    await screenshotAndLog(page, capture, `E-checkout-${testInfo.project.name}`);
    expect(capture.httpErrors, JSON.stringify(capture.httpErrors)).toEqual([]);

    await page.getByRole('button', { name: /place order/i }).click();
    await page.waitForURL((u) => u.pathname.includes('/checkout/confirmation/'));
    await screenshotAndLog(page, capture, `E-checkout-confirmation-${testInfo.project.name}`);
    expect(capture.httpErrors, JSON.stringify(capture.httpErrors)).toEqual([]);
});
