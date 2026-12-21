import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test as base, expect  } from '@playwright/test';
import type { BrowserContextOptions, Page } from '@playwright/test';
import { BASE_URL, serverEnv } from './server';
import { PROTOTYPE } from './ui.config';

const REPO = resolve(import.meta.dirname, '../../../..');

/** A prototype page, opened from disk: the hi-fi's unless another prototype is named. */
export const protoUrl = (file: string, prototype: string = PROTOTYPE): string => `file://${resolve(REPO, prototype, file)}`;

/** A path in the repository, for specs that read the designers' files. */
export const repoPath = (path: string): string => resolve(REPO, path);

/** A day as a date field shows and takes it, DD/MM/YYYY, from YYYY-MM-DD. */
export const dmy = (iso: string): string => iso.split('-').reverse().join('/');

/** Today in Malaysia, the day the server's forms start from, YYYY-MM-DD. */
export const malaysianToday = (): string => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kuala_Lumpur' });

/** Records the seed made, by kind: their ids change each time the data is built. */
export function seeded(): Record<string, string> {
    return JSON.parse(readFileSync(resolve(import.meta.dirname, '.auth/ids.json'), 'utf8'));
}

/**
 * The computed values of some CSS properties on the first element a selector finds. Colours are painted and read back
 * as `rgb(r, g, b)` (or `rgba`), so a token written as color-mix() or oklch compares with the prototype's hex.
 */
export function measure(page: Page, selector: string, props: readonly string[]): Promise<Record<string, string>> {
    return page
        .locator(selector)
        .first()
        .evaluate((el, props) => {
            const style = getComputedStyle(el);
            const canvas = document.createElement('canvas').getContext('2d', { willReadFrequently: true })!;
            const painted = (color: string): string => {
                canvas.clearRect(0, 0, 1, 1);
                canvas.fillStyle = color;
                canvas.fillRect(0, 0, 1, 1);
                const [r, g, b, a] = canvas.getImageData(0, 0, 1, 1).data;

                return a === 255 ? `rgb(${r}, ${g}, ${b})` : `rgba(${r}, ${g}, ${b}, ${Math.round((a / 255) * 100) / 100})`;
            };

            return Object.fromEntries(
                props.map((p) => {
                    const value = style.getPropertyValue(p);

                    return [p, p.endsWith('color') ? painted(value) : value];
                }),
            );
        }, props);
}

/** Opens an app page and waits until its deferred props and charts have loaded. */
export async function open(page: Page, path: string): Promise<void> {
    await page.goto(path);
    await page.waitForLoadState('networkidle');
}

export const test = base.extend<{ proto: Page; errors: string[] }, { workerStorageState: string }>({
    storageState: ({ workerStorageState }, use) => use(workerStorageState),
    // A session of the worker's own: the tests run side by side, and the app keeps a whole session per request, so on
    // one shared session a test's request lands between another's save and the page it opens and takes its toast.
    // Signed in once through Keycloak in the global setup, each worker signs in again from that Keycloak session
    // without the app's cookies, which gives it a new app session.
    workerStorageState: [
        async ({ browser }, use, workerInfo) => {
            const staff = JSON.parse(readFileSync(resolve(import.meta.dirname, '.auth/staff.json'), 'utf8')) as Exclude<BrowserContextOptions['storageState'], string | undefined>;
            const keycloak = staff.cookies.filter((cookie) => cookie.name !== serverEnv.SESSION_COOKIE && cookie.name !== 'XSRF-TOKEN');
            const context = await browser.newContext({ storageState: { cookies: keycloak, origins: [] } });
            const page = await context.newPage();
            await page.goto(`${BASE_URL}/members`);
            await page.waitForURL(`${BASE_URL}/members`);
            const file = resolve(import.meta.dirname, `.auth/worker-${workerInfo.parallelIndex}.json`);
            await context.storageState({ path: file });
            await context.close();
            await use(file);
        },
        { scope: 'worker' },
    ],
    // The prototype, at the test's viewport, without the app's sign-in.
    proto: async ({ browser, viewport }, use) => {
        const context = await browser.newContext({ viewport, storageState: undefined });
        await use(await context.newPage());
        await context.close();
    },
    // Every test fails on an uncaught error in the app page.
    errors: [
        async ({ page }, use) => {
            const errors: string[] = [];
            page.on('pageerror', (error) => errors.push(error.message));
            await use(errors);
            expect(errors, 'uncaught errors in the page').toEqual([]);
        },
        { auto: true },
    ],
});

export { expect };
