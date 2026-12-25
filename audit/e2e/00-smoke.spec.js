import { test, expect } from '@playwright/test';
import { captureConsoleAndNetwork, screenshotAndLog } from './helpers.js';

test('storefront home loads', async ({ page }, testInfo) => {
    const capture = captureConsoleAndNetwork(page);
    await page.goto('/');
    await expect(page).toHaveTitle(/OneMarket247/);
    await screenshotAndLog(page, capture, `A00-home-${testInfo.project.name}`);
    expect(capture.httpErrors, JSON.stringify(capture.httpErrors)).toEqual([]);
});

test('admin login loads', async ({ page }, testInfo) => {
    const capture = captureConsoleAndNetwork(page);
    await page.goto('/admin/login');
    await expect(page.locator('body')).toBeVisible();
    await screenshotAndLog(page, capture, `A00-admin-login-${testInfo.project.name}`);
    expect(capture.httpErrors, JSON.stringify(capture.httpErrors)).toEqual([]);
});

test('vendor login loads', async ({ page }, testInfo) => {
    const capture = captureConsoleAndNetwork(page);
    await page.goto('/vendor/login');
    await expect(page.locator('body')).toBeVisible();
    await screenshotAndLog(page, capture, `A00-vendor-login-${testInfo.project.name}`);
    expect(capture.httpErrors, JSON.stringify(capture.httpErrors)).toEqual([]);
});
