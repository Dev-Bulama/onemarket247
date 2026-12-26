import { test, expect, captureConsoleAndNetwork, screenshotAndLog } from './helpers.js';

test('admin dashboard shows the 2FA reminder, and the setup page renders', async ({ page }, testInfo) => {
    const capture = captureConsoleAndNetwork(page);

    await page.goto('/admin/login');
    await page.locator('input[type="email"]').fill('admin@onemarket247.test');
    await page.locator('input[type="password"]').fill('password');
    await page.getByRole('button', { name: /log in|sign in/i }).click();
    await page.waitForURL((u) => !u.pathname.includes('/login'));

    await page.waitForTimeout(1000);
    await screenshotAndLog(page, capture, `2FA-admin-dashboard-reminder-${testInfo.project.name}`);
    await expect(page.getByText(/two-factor authentication is not set up/i)).toBeVisible();

    await page.getByRole('link', { name: /set up now/i }).click();
    await page.waitForLoadState('networkidle');
    await screenshotAndLog(page, capture, `2FA-admin-setup-page-${testInfo.project.name}`);
    await expect(page.getByText(/verification code/i)).toBeVisible();
});
