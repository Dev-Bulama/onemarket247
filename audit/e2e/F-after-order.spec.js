// Category F: after-order actions (cancel).
import { test, expect, captureConsoleAndNetwork, screenshotAndLog } from './helpers.js';

test.use({ storageState: 'audit/e2e/.auth/customer.json' });

test('customer can cancel an order that has not shipped yet', async ({ page }, testInfo) => {
    const capture = captureConsoleAndNetwork(page);

    await page.goto('/account/orders/f4543a02-5ae3-4e60-b568-bc739ef4656a');
    await screenshotAndLog(page, capture, `F-order-confirmed-before-cancel-${testInfo.project.name}`);

    await page.locator('input[name="reason"]').fill('Audit E2E test cancellation');
    await page.getByRole('button', { name: /cancel eligible items/i }).click();
    await page.waitForLoadState('networkidle');
    await screenshotAndLog(page, capture, `F-order-confirmed-after-cancel-${testInfo.project.name}`);
    await expect(page.getByText(/cancelled/i).first()).toBeVisible();
});

test('a delivered order cannot be cancelled (no cancel option shown)', async ({ page }, testInfo) => {
    const capture = captureConsoleAndNetwork(page);

    await page.goto('/account/orders/01e097ec-7f72-40ad-9a7a-e1e28beedae2');
    await screenshotAndLog(page, capture, `F-order-delivered-${testInfo.project.name}`);
    await expect(page.getByRole('button', { name: /cancel eligible items/i })).toHaveCount(0);
});
