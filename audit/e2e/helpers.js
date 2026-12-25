// Shared console/network capture + base fixtures for every audit E2E spec.
import { test as base, expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

// This sandbox's network policy blocks these hosts outright (confirmed via
// the agent-proxy's own diagnostics, not a guess). Without this, every
// page.goto() hangs for ~60s per blocked host waiting on the proxy to give
// up, which made the whole suite extremely slow. Aborting them immediately
// keeps load times realistic and doesn't affect what's being tested — the
// app's own behavior when a CDN is unreachable is a separate, already-logged
// concern (BUG-003), not something this harness needs to wait out. cdnjs is
// still a real page dependency (Font Awesome) and still appears unstyled
// in these screenshots; see audit/04-BUGS.md.
const BLOCKED_HOSTS = ['cdnjs.cloudflare.com', 'fonts.bunny.net', 'picsum.photos', 'ui-avatars.com'];

export const test = base.extend({
    page: async ({ page }, use) => {
        for (const host of BLOCKED_HOSTS) {
            await page.route(`https://${host}/**`, (route) => route.abort());
        }
        await use(page);
    },
});

export { expect };

export function captureConsoleAndNetwork(page) {
    const consoleErrors = [];
    const networkFailures = [];
    const httpErrors = [];

    page.on('console', (msg) => {
        if (msg.type() === 'error') {
            consoleErrors.push(msg.text());
        }
    });
    page.on('pageerror', (err) => {
        consoleErrors.push(`pageerror: ${err.message}`);
    });
    page.on('requestfailed', (req) => {
        networkFailures.push(`${req.method()} ${req.url()} — ${req.failure()?.errorText}`);
    });
    page.on('response', (res) => {
        if (res.status() >= 400) {
            httpErrors.push(`${res.status()} ${res.request().method()} ${res.url()}`);
        }
    });

    return { consoleErrors, networkFailures, httpErrors };
}

export async function screenshotAndLog(page, capture, name) {
    const dir = `audit/screenshots/${process.env.AUDIT_SCREENSHOT_PHASE || 'before'}`;
    fs.mkdirSync(dir, { recursive: true });
    await page.screenshot({ path: path.join(dir, `${name}.png`), fullPage: true });

    const logPath = path.join(dir, `${name}.log.json`);
    fs.writeFileSync(logPath, JSON.stringify(capture, null, 2));

    return capture;
}
