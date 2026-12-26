// AUDIT (audit/full-repair branch): E2E/screenshot harness for the
// full-repair engagement. Not part of the project's normal toolchain
// (no E2E tool existed before this). See audit/PROGRESS.md.
import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
    testDir: './audit/e2e',
    fullyParallel: false,
    retries: 0,
    workers: 1,
    reporter: [['list'], ['html', { outputFolder: 'audit/e2e-report', open: 'never' }]],
    use: {
        baseURL: 'http://127.0.0.1:8000',
        trace: 'retain-on-failure',
        launchOptions: {
            executablePath: '/opt/pw-browsers/chromium',
        },
    },
    projects: [
        {
            name: 'setup',
            testMatch: /.*\.setup\.js/,
            use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 },
        },
        {
            name: 'desktop',
            testIgnore: /.*\.setup\.js/,
            use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 },
            dependencies: ['setup'],
        },
        {
            name: 'mobile-web',
            testIgnore: /.*\.setup\.js/,
            use: { ...devices['Desktop Chrome'], viewport: { width: 390, height: 844 }, deviceScaleFactor: 1 },
            dependencies: ['setup'],
        },
    ],
});
