// Category J: registration edge cases.
import { test, expect, captureConsoleAndNetwork, screenshotAndLog } from './helpers.js';

test('registering with an email that already exists shows a validation error, not a crash', async ({ page }, testInfo) => {
    const capture = captureConsoleAndNetwork(page);

    await page.goto('/register');
    await page.locator('input[name="name"]').fill('Duplicate Test');
    await page.locator('input[name="email"]').fill('audit.customer@onemarket247.test');
    await page.locator('input[name="password"]').fill('password123');
    await page.locator('input[name="password_confirmation"]').fill('password123');
    await page.getByRole('button', { name: /register|sign up|create account/i }).click();
    await page.waitForLoadState('networkidle');

    await screenshotAndLog(page, capture, `J-duplicate-registration-${testInfo.project.name}`);
    expect(capture.httpErrors.filter((e) => e.status >= 500), 'no server error').toEqual([]);
    await expect(page.getByText(/already been taken|already registered|already exists/i)).toBeVisible();
});
