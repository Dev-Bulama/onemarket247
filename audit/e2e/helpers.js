// Shared console/network capture for every audit E2E spec.
import fs from 'node:fs';
import path from 'node:path';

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
    const dir = 'audit/screenshots/before';
    fs.mkdirSync(dir, { recursive: true });
    await page.screenshot({ path: path.join(dir, `${name}.png`), fullPage: true });

    const logPath = path.join(dir, `${name}.log.json`);
    fs.writeFileSync(logPath, JSON.stringify(capture, null, 2));

    return capture;
}
