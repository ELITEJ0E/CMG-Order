// Captures every Dashboard page for the merge request's before / after screenshots.
//
//   cp docs/plans/dashboard/mr-screenshots/capture.mjs "$TMPDIR/"
//   git switch --detach 7682e0b && node "$TMPDIR/capture.mjs" before   # the branch's start, before any UI change
//   git switch feature/dashboard && node docs/plans/dashboard/mr-screenshots/capture.mjs after
//
// Needs the Dashboard on :8000 (bin/dev) with GENIE_AUTH_MODE=local, signed in as Hungry House's CEO (Tenant 3).
// Writes <label>/<width>/<page>.png and <label>/manifest.json (each page's URL, status and browser errors).
// "after" reuses the URLs "before" resolved (the outlet, item and category it picked), so each pair shows the same thing.
// Once both runs exist, writes compare.md: one before | after table per width, for the MR description.
// After every run, rebuilds gallery.html (see gallery.mjs) to compare the pairs locally.

import { createRequire } from 'node:module';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

// Output always lands in the repo's mr-screenshots folder, wherever this file runs from: the "before" run uses a copy
// outside the repo, because checking out the branch's start commit removes this file.
const REPO = '/Users/bx.chiew/dev/work/genie-suite';
const HERE = join(REPO, 'docs/plans/dashboard/mr-screenshots');

const require = createRequire(`${REPO}/package.json`);
const { chromium } = require('playwright');
const label = process.argv[2];
if (!['before', 'after'].includes(label)) {
    console.error('usage: capture.mjs before|after');
    process.exit(1);
}

const BASE = process.env.DASHBOARD_URL ?? 'http://localhost:8000';
const EMAIL = process.env.DASHBOARD_EMAIL ?? 'ceo@hungryhouse.com';
const PASSWORD = process.env.DASHBOARD_PASSWORD ?? 'genie123';
// July 2026 has full data for Hungry House (see handoff-ia-v03.md).
// The long form on purpose: the start commit reads only this one, and the branch still reads it.
const PERIOD = 'period=monthly&startDate=2026-07-01&endDate=2026-07-31';
// 1440: the desktop the design is drawn at. 1024: under 1128, where side panels go over the page and the rail folds.
const WIDTHS = [
    { name: '1440', width: 1440, height: 900 },
    { name: '1024', width: 1024, height: 768 },
];

// Pages with a fixed URL, and what to open first if anything (STEPS). Detail pages are found from their list pages below.
const PAGES = [
    ['01-my-dashboard', '/'],
    ['01b-my-dashboard-edit', '/', 'edit'],
    ['01c-my-dashboard-add-cards', '/', 'add-cards'],
    ['02-sales', '/sales'],
    ['03-operations-performance', '/operations'],
    ['04-operations-fulfillment', '/operations/fulfillment'],
    ['05-outlets', '/outlets'],
    ['07-menu', '/menu'],
    ['08-menu-all-items', '/menu/items'],
    ['09-menu-all-categories', '/menu/categories'],
    ['13-members', '/members'],
    ['14-loyalty', '/loyalty'],
    ['15-ask', '/ask'],
];
// [name, list page, link prefix]: the first link on the list page that starts with the prefix.
const DISCOVERED = [
    ['06-outlet-details', '/outlets', '/outlet?'],
    ['10-menu-category', '/menu/categories', '/menu/categories/'],
    ['12-menu-item-details', '/menu/items', '/menu/item?'],
];
// [name, page it is found on, link prefix]: a sub-category from the category page.
const SUBCATEGORY = ['11-menu-subcategory', '10-menu-category', '/subcategories/'];

// Clicks before the shot. Neither saves: only Done stores a layout, so the CEO's board is left as it is.
const STEPS = {
    edit: async (page) => {
        await page.getByRole('button', { name: 'Customise My Dashboard' }).click();
        await page.locator('[data-customise-add]').waitFor();
    },
    'add-cards': async (page) => {
        await STEPS.edit(page);
        await page.locator('[data-customise-add]').click();
        await page.getByRole('dialog', { name: 'Add Cards' }).or(page.getByLabel('Add Cards')).first().waitFor();
    },
};

const withPeriod = (path) => path + (path.includes('?') ? '&' : '?') + PERIOD;

async function signIn(page) {
    await page.goto(`${BASE}/login`);
    await page.fill('#email', EMAIL);
    await page.fill('#password', PASSWORD);
    await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login')), page.click('[data-test="login-button"]')]);
}

async function firstLink(page, path, prefix) {
    await page.goto(BASE + withPeriod(path), { waitUntil: 'networkidle' });
    const href = await page.evaluate((p) => {
        const a = [...document.querySelectorAll('a[href]')].find((el) => {
            const u = new URL(el.href, location.href);
            return (u.pathname + u.search).includes(p) && !(u.pathname + u.search).endsWith(p);
        });
        if (!a) return null;
        // Keep only what picks the record; the filters are the defaults plus PERIOD, added on each visit.
        const u = new URL(a.href, location.href);
        const keep = new URLSearchParams();
        for (const k of ['id', 'code']) if (u.searchParams.has(k)) keep.set(k, u.searchParams.get(k));
        const q = keep.toString();
        return u.pathname + (q ? `?${q}` : '');
    }, prefix);
    return href;
}

async function resolveUrls(page) {
    const beforeManifest = join(HERE, 'before', 'manifest.json');
    if (label === 'after' && existsSync(beforeManifest)) {
        // The pages "before" captured, at the same URLs, plus any page added to PAGES since (a page new in this branch).
        const urls = JSON.parse(readFileSync(beforeManifest, 'utf8')).pages.map((p) => [p.name, p.path]);
        for (const p of PAGES) if (!urls.some(([n]) => n === p[0])) urls.push(p);
        return urls.sort(([a], [b]) => a.localeCompare(b));
    }
    const urls = [...PAGES];
    for (const [name, list, prefix] of DISCOVERED) {
        const path = await firstLink(page, list, prefix);
        if (path) urls.push([name, path]);
        else console.warn(`! ${name}: no link starting ${prefix} on ${list}`);
    }
    const category = urls.find(([n]) => n === SUBCATEGORY[1]);
    if (category) {
        const path = await firstLink(page, category[1], SUBCATEGORY[2]);
        if (path) urls.push([SUBCATEGORY[0], path]);
    }
    return urls.sort(([a], [b]) => a.localeCompare(b));
}

async function capture(page, name, path, dir, step) {
    const errors = [];
    const onConsole = (m) => m.type() === 'error' && errors.push(m.text());
    const onError = (e) => errors.push(String(e));
    page.on('console', onConsole);
    page.on('pageerror', onError);
    const res = await page.goto(BASE + withPeriod(path), { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready);
    if (step) await STEPS[step](page);
    await page.waitForTimeout(400); // charts draw after their first layout
    const file = join(dir, `${name}.png`);
    await page.screenshot({ path: file, fullPage: true, animations: 'disabled' });
    page.off('console', onConsole);
    page.off('pageerror', onError);
    const finalPath = new URL(page.url()).pathname;
    return { name, path, status: res?.status() ?? null, landedOn: finalPath, errors };
}

function writeCompare() {
    const read = (l) => JSON.parse(readFileSync(join(HERE, l, 'manifest.json'), 'utf8'));
    const before = read('before');
    const after = read('after');
    const names = [...new Set([...before.pages, ...after.pages].map((p) => p.name))].sort();
    let md = '# Dashboard UI: before and after\n\n';
    md += `Captured at ${before.capturedAt} (before, ${before.commit}) and ${after.capturedAt} (after, ${after.commit}). `;
    md += `Hungry House, ${PERIOD.replaceAll('&', ', ')}.\n`;
    for (const w of WIDTHS) {
        md += `\n## ${w.width} × ${w.height}\n\n| Page | Before | After |\n|---|---|---|\n`;
        for (const n of names) {
            const cell = (l, m) => (m.pages.some((p) => p.name === n) ? `![${n} ${l}](${l}/${w.name}/${n}.png)` : '—');
            md += `| ${n} | ${cell('before', before)} | ${cell('after', after)} |\n`;
        }
    }
    writeFileSync(join(HERE, 'compare.md'), md);
    console.log('wrote compare.md');
}

const { execSync } = await import('node:child_process');
const commit = execSync('git rev-parse --short HEAD', { cwd: REPO }).toString().trim();
const dirty = execSync('git status --porcelain -- apps/dashboard packages', { cwd: REPO }).toString().trim() !== '';

const browser = await chromium.launch({ headless: true, channel: 'chrome' });
const context = await browser.newContext({ viewport: WIDTHS[0], deviceScaleFactor: 2, reducedMotion: 'reduce' });
// Laravel Debugbar (local only) is fixed to the bottom of the window and would sit across every shot.
await context.addInitScript(() => {
    document.addEventListener('DOMContentLoaded', () => {
        const s = document.createElement('style');
        s.textContent = '.phpdebugbar, .phpdebugbar-openhandler, .phpdebugbar-openhandler-overlay { display: none !important; }';
        document.head.appendChild(s);
    });
});
const page = await context.newPage();
await signIn(page);
const urls = await resolveUrls(page);

const results = [];
for (const w of WIDTHS) {
    await page.setViewportSize({ width: w.width, height: w.height });
    const dir = join(HERE, label, w.name);
    mkdirSync(dir, { recursive: true });
    for (const [name, path, step] of urls) {
        const r = await capture(page, name, path, dir, step);
        if (w === WIDTHS[0]) results.push(r);
        const flag = r.status !== 200 ? ` [${r.status}]` : r.errors.length ? ` [${r.errors.length} errors]` : '';
        console.log(`${label} ${w.name} ${name} ${path}${flag}`);
    }
}
await browser.close();

writeFileSync(
    join(HERE, label, 'manifest.json'),
    JSON.stringify({ label, commit: commit + (dirty ? '+dirty' : ''), capturedAt: new Date().toISOString(), base: BASE, period: PERIOD, pages: results }, null, 2) + '\n',
);
if (existsSync(join(HERE, 'before', 'manifest.json')) && existsSync(join(HERE, 'after', 'manifest.json'))) writeCompare();
// From the repo, not beside this file: the "before" run is a copy in $TMPDIR, at a commit that has no gallery.mjs.
const gallery = join(HERE, 'gallery.mjs');
if (existsSync(gallery)) await import(pathToFileURL(gallery).href);
