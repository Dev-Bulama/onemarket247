import { test as setup } from './helpers.js';
import fs from 'node:fs';

const PASSWORD = 'password';

// Filament's admin login form and the plain-Blade customer/vendor forms
// render labels differently enough (required-field "*" mark, show/hide
// password toggle buttons with "password" in their own aria-label) that
// getByLabel is unreliable across both. Both forms have exactly one each
// of these input types, so target by type instead.
//
// Skips re-login if a storageState file already exists — this suite reruns
// the setup project on every invocation, and the local dev server's login
// throttle (shared across runs) makes repeated real logins flaky.  Delete
// audit/e2e/.auth/ to force fresh logins (e.g. after reseeding the DB).
async function login(page, { url, email, storageState }) {
    const path = `audit/e2e/.auth/${storageState}.json`;
    if (fs.existsSync(path)) {
        return;
    }

    await page.goto(url);
    await page.locator('input[type="email"]').fill(email);
    await page.locator('input[type="password"]').fill(PASSWORD);
    await page.getByRole('button', { name: /log in|sign in/i }).click();
    await page.waitForURL((u) => !u.pathname.includes('/login'));
    await page.context().storageState({ path });
}

setup('authenticate as customer', ({ page }) => login(page, {
    url: '/login', email: 'audit.customer@onemarket247.test', storageState: 'customer',
}));

setup('authenticate as vendor', ({ page }) => login(page, {
    url: '/vendor/login', email: 'audit.vendor.approved@onemarket247.test', storageState: 'vendor',
}));

setup('authenticate as admin', ({ page }) => login(page, {
    url: '/admin/login', email: 'admin@onemarket247.test', storageState: 'admin',
}));

setup('authenticate as catalog staff', ({ page }) => login(page, {
    url: '/admin/login', email: 'audit.staff.catalog-staff@onemarket247.test', storageState: 'staff-catalog',
}));

setup('authenticate as support staff', ({ page }) => login(page, {
    url: '/admin/login', email: 'audit.staff.support-staff@onemarket247.test', storageState: 'staff-support',
}));

setup('authenticate as finance staff', ({ page }) => login(page, {
    url: '/admin/login', email: 'audit.staff.finance-staff@onemarket247.test', storageState: 'staff-finance',
}));
