// Category F: after-order actions (cancel).
import { test, expect, captureConsoleAndNetwork, screenshotAndLog } from './helpers.js';

test.use({ storageState: 'audit/e2e/.auth/customer.json' });

// Order UUIDs are randomly generated on every reseed, so navigate to the
// order by its stable AUDIT-{STATUS} order number from the list instead of
// hardcoding a UUID.
async function gotoOrder(page, orderNumber) {
    await page.goto('/account/orders');
    const link = page.getByText(orderNumber, { exact: true });
    if (! (await link.isVisible().catch(() => false))) {
        await page.getByRole('link', { name: '2' }).click();
    }
    await page.getByText(orderNumber, { exact: true }).click();
}

test('customer can cancel an order that has not shipped yet', async ({ page }, testInfo) => {
    const capture = captureConsoleAndNetwork(page);

    await gotoOrder(page, 'AUDIT-CONFIRMED');
    await screenshotAndLog(page, capture, `F-order-confirmed-before-cancel-${testInfo.project.name}`);

    await page.locator('input[name="reason"]').fill('Audit E2E test cancellation');
    await page.getByRole('button', { name: /cancel eligible items/i }).click();
    await page.waitForLoadState('networkidle');
    await screenshotAndLog(page, capture, `F-order-confirmed-after-cancel-${testInfo.project.name}`);
    await expect(page.getByText(/cancelled/i).first()).toBeVisible();
});

test('a delivered order cannot be cancelled (no cancel option shown)', async ({ page }, testInfo) => {
    const capture = captureConsoleAndNetwork(page);

    await gotoOrder(page, 'AUDIT-DELIVERED');
    await screenshotAndLog(page, capture, `F-order-delivered-${testInfo.project.name}`);
    await expect(page.getByRole('button', { name: /cancel eligible items/i })).toHaveCount(0);
});
