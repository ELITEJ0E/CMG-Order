import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { chromium } from '@playwright/test';
import { APP, BASE_URL, serverEnv } from './server';
import { STAFF } from './ui.config';

const AUTH = resolve(import.meta.dirname, '.auth');

/**
 * Before any spec: the fixed data copied fresh (tests/ui/database.php), the pages' assets checked, and staff signed
 * in once through the dev Keycloak, the cookies saved for every test.
 */
export default async function globalSetup(): Promise<void> {
    const ids = execFileSync('php', ['tests/ui/database.php'], {
        cwd: APP,
        env: { ...process.env, ...serverEnv },
        stdio: ['ignore', 'pipe', 'inherit'],
        encoding: 'utf8',
    });
    mkdirSync(AUTH, { recursive: true });
    const lines = ids.trim().split('\n');
    lines.slice(0, -1).forEach((line) => console.log(line));
    writeFileSync(resolve(AUTH, 'ids.json'), lines.at(-1)!);

    await checkAssets();
    await signIn();
}

/** The Vite dev server bin/dev runs, or a build: without either every page is blank. */
async function checkAssets(): Promise<void> {
    const hot = resolve(APP, 'public/hot');

    if (existsSync(hot)) {
        const vite = readFileSync(hot, 'utf8').trim();
        const up = await fetch(`${vite}/@vite/client`).then((r) => r.ok, () => false);

        if (!up) {
            throw new Error(`public/hot points at ${vite}, which is not answering. Start bin/dev, or delete public/hot and run pnpm build.`);
        }

        return;
    }

    if (!existsSync(resolve(APP, 'public/build/manifest.json'))) {
        throw new Error('No Vite dev server (public/hot) and no build (public/build). Start bin/dev or run pnpm build.');
    }
}

async function signIn(): Promise<void> {
    const browser = await chromium.launch({ channel: 'chrome' });
    const page = await browser.newPage();
    await page.goto(`${BASE_URL}/members`);
    await page.fill('#username', STAFF.email);

    // The realm asks for the username, then the password.
    if (!(await page.locator('#password').isVisible())) {
        await page.click('#kc-login');
    }

    await page.fill('#password', STAFF.password);
    await page.click('#kc-login');
    await page.waitForURL(`${BASE_URL}/**`);
    await page.context().storageState({ path: resolve(AUTH, 'staff.json') });
    await browser.close();
}
