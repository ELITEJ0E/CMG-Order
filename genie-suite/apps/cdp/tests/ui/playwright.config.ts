import { resolve } from 'node:path';
import { defineConfig } from '@playwright/test';
import { APP, BASE_URL, PORT, serverEnv } from './server';

export default defineConfig({
    testDir: 'specs',
    outputDir: '.results',
    snapshotPathTemplate: '{testDir}/__screenshots__/{testFilePath}/{arg}-{projectName}{ext}',
    fullyParallel: true,
    workers: 6,
    forbidOnly: !!process.env.CI,
    reporter: [['list'], ['html', { outputFolder: '.report', open: 'never' }]],
    globalSetup: './global-setup.ts',
    expect: { timeout: 5_000 },
    use: {
        baseURL: BASE_URL,
        channel: 'chrome',
        storageState: resolve(import.meta.dirname, '.auth/staff.json'),
        testIdAttribute: 'data-test',
        locale: 'en-MY',
        timezoneId: 'Asia/Kuala_Lumpur',
        trace: 'retain-on-failure',
    },
    // The read-only specs run at both sizes first; the journeys change the data, so they run after them, once.
    projects: [
        { name: 'desktop', testIgnore: 'journeys/**', use: { viewport: { width: 1440, height: 900 } } },
        { name: 'phone', testIgnore: 'journeys/**', use: { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } },
        { name: 'journeys', testMatch: 'journeys/**', dependencies: ['desktop', 'phone'], use: { viewport: { width: 1440, height: 900 } } },
    ],
    webServer: {
        command: `php artisan serve --port=${PORT} --no-reload`,
        cwd: APP,
        url: `${BASE_URL}/up`,
        env: serverEnv,
        reuseExistingServer: false,
        stdout: 'ignore',
        stderr: 'pipe',
        timeout: 30_000,
    },
});
