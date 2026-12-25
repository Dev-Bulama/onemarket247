// Category B: vendor onboarding wizard (guest -> submitted application).
import { test, expect, captureConsoleAndNetwork, screenshotAndLog } from './helpers.js';
import path from 'node:path';

test('a new vendor can complete the onboarding wizard and submit an application', async ({ page }, testInfo) => {
    const capture = captureConsoleAndNetwork(page);
    const unique = Date.now();

    await page.goto('/vendor/register');
    await screenshotAndLog(page, capture, `B-vendor-register-step1-${testInfo.project.name}`);

    // Step 1 — business
    await page.locator('input[name="full_name"]').fill('Audit New Vendor Owner');
    await page.locator('input[name="email"]').fill(`audit.new.vendor.${unique}@onemarket247.test`);
    await page.locator('input[name="phone"]').fill(`+1500${unique}`.slice(0, 15));
    await page.locator('input[name="business_name"]').fill('Audit New Vendor Business');
    await page.locator('button.step-next[data-next="2"]').click();

    // Step 2 — store
    await page.locator('input[name="store_name"]').fill(`Audit New Vendor Store ${unique}`);
    await page.locator('button.step-next[data-next="3"]').click();

    // Step 3 — banking
    await page.locator('input[name="bank_name"]').fill('Audit Test Bank');
    await page.locator('input[name="bank_account_name"]').fill('Audit New Vendor Business');
    await page.locator('input[name="bank_account_number"]').fill('0123456789');
    await page.locator('button.step-next[data-next="4"]').click();

    // Step 4 — documents + terms
    await screenshotAndLog(page, capture, `B-vendor-register-step4-${testInfo.project.name}`);
    await page.locator('input[name="identity_document"]').setInputFiles(
        path.resolve('/tmp/claude-0/s/146792769869/scratchpad/fixtures/identity.pdf'),
    );
    await page.locator('input[name="business_registration_document"]').setInputFiles(
        path.resolve('/tmp/claude-0/s/146792769869/scratchpad/fixtures/business-reg.pdf'),
    );
    await page.locator('input[name="terms"]').check();

    await page.getByRole('button', { name: /submit/i }).click();
    await page.waitForURL((u) => u.pathname.includes('/vendor/register/submitted'));
    await screenshotAndLog(page, capture, `B-vendor-register-submitted-${testInfo.project.name}`);
    expect(capture.httpErrors, JSON.stringify(capture.httpErrors)).toEqual([]);
});

test('an admin can approve a pending vendor application', async ({ browser }, testInfo) => {
    const context = await browser.newContext({ storageState: 'audit/e2e/.auth/admin.json' });
    const page = await context.newPage();
    const capture = captureConsoleAndNetwork(page);

    await page.goto('/admin/vendor-applications/1');
    await screenshotAndLog(page, capture, `B-admin-vendor-application-view-${testInfo.project.name}`);

    await page.getByRole('button', { name: 'Approve', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm' }).click();
    await expect(page.getByText(/vendor application approved/i)).toBeVisible({ timeout: 10000 });
    await screenshotAndLog(page, capture, `B-admin-vendor-application-approved-${testInfo.project.name}`);
});

test('a newly-approved vendor can set a password from the emailed link and log in', async ({ page }, testInfo) => {
    const capture = captureConsoleAndNetwork(page);

    const fs = await import('node:fs');
    const log = fs.readFileSync('storage/logs/laravel.log', 'utf8');
    const section = log.split('Your OneMarket247 vendor application has been approved!').pop();
    const match = section.match(/href="(http:\/\/127\.0\.0\.1:8000\/vendor\/reset-password\/[^"]+)"/);
    expect(match, 'password-reset link not found in the mail log').toBeTruthy();
    const resetUrl = match[1].replace(/&amp;/g, '&').replace('http://127.0.0.1:8000', '');

    await page.goto(resetUrl);
    await screenshotAndLog(page, capture, `B-vendor-reset-password-${testInfo.project.name}`);

    await page.locator('input[type="password"]').first().fill('audit-password-123');
    await page.locator('input[type="password"]').last().fill('audit-password-123');
    await page.getByRole('button', { name: /reset password|set password|save/i }).click();
    await page.waitForURL((u) => !u.pathname.includes('reset-password'), { timeout: 10000 });
    await screenshotAndLog(page, capture, `B-vendor-reset-password-done-${testInfo.project.name}`);
    expect(capture.httpErrors, JSON.stringify(capture.httpErrors)).toEqual([]);
});
