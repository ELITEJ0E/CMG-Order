import type { Page } from '@playwright/test';
import { expect, open, seeded, test } from '../fixtures';

/**
 * The shell's v1.1 pieces (`shell.js`): the top bar's trail on a record's or a builder's page, and the top bar's Search,
 * data status and notifications (W3b), its Export, and the Search field's × (W3c).
 */
test.describe('the top bar trail', () => {
    test("names a record's list, its kind and, once its header scrolls away, its name", async ({ page, isMobile }) => {
        const { segment } = seeded();
        await open(page, `/segments/${segment}`);
        const trail = page.getByTestId('page-trail');
        const name = (await page.getByTestId('segment-name').textContent())!.trim();

        await expect(trail.getByTestId('page-trail-list')).toHaveText('All Segments');
        await expect(trail.getByTestId('page-trail-list')).toHaveAttribute('href', '/segments/library');
        await expect(trail.getByTestId('page-trail-kind')).toHaveText('Segment');
        const entity = trail.getByTestId('page-trail-name');
        await expect(entity).toHaveText(name);
        await expect(entity).not.toHaveClass(/is-shown/);

        if (isMobile) {
            // No room on a phone: the list and the kind only.
            await expect(entity).toBeHidden();

            return;
        }

        await page.locator('[scroll-region]').evaluate((region) => region.scrollTo(0, region.scrollHeight));
        await expect(entity).toHaveClass(/is-shown/);
        await expect(entity).toHaveCSS('opacity', '1');
        await page.locator('[scroll-region]').evaluate((region) => region.scrollTo(0, 0));
        await expect(entity).not.toHaveClass(/is-shown/);
    });

    test("on a builder, names the list and the kind, as v1.1's `frameHead`", async ({ page }) => {
        const { segment } = seeded();
        await open(page, `/segments/${segment}/edit`);
        const trail = page.getByTestId('page-trail');

        await expect(trail.getByTestId('page-trail-list')).toHaveText('All Segments');
        await expect(trail.getByTestId('page-trail-kind')).toHaveText('Segment');
        await expect(trail.getByTestId('page-trail-name')).toHaveCount(0);
        await expect(page.getByTestId('page-title')).toHaveCount(0);
    });
});

test.describe('the top bar', () => {
    test('holds Search, the data status, Setup and the bell; on a phone Search keeps its icon and `/`, and the data status is left out', async ({ page, isMobile }) => {
        await open(page, '/');
        const search = page.getByTestId('search-button');
        const status = page.getByTestId('data-status');
        const bell = page.getByTestId('notifications-button');

        await expect(search.locator('kbd')).toHaveText('/');
        await expect((await search.boundingBox())!.height).toBe(26);
        await expect((await bell.boundingBox())!.width).toBe(28);

        if (isMobile) {
            await expect(search.getByTestId('search-button-word')).toBeHidden();
            await expect(status).toBeHidden();
            // Nothing past the screen's edge.
            expect((await bell.boundingBox())!.x + 28).toBeLessThanOrEqual(390);

            return;
        }

        await expect(search.getByTestId('search-button-word')).toHaveText('Search');
        await expect(status.locator('[data-slot="data-status-words"]')).toContainText(/^Updated /);
        const order = await Promise.all([search, status, page.getByTestId('setup-button'), bell].map(async (control) => (await control.boundingBox())!.x));
        expect(order).toEqual([...order].sort((a, b) => a - b));
    });

    test('the data status opens Last synced with the day the figures run to, and Sync Now follows the build, then reloads', async ({ page, isMobile }) => {
        test.skip(isMobile, 'The data status is left out under 560px.');
        await open(page, '/');
        const status = page.getByTestId('data-status');
        await status.locator('[data-slot="data-status-words"]').click();
        const popover = page.locator('[data-slot="data-status-popover"]');
        await expect(popover).toContainText('Last synced');
        await expect(popover).toContainText(/Figures as of \d{1,2} \p{L}+ \d{4}/u);
        // Measured once its zoom-in has finished.
        await expect.poll(async () => Math.round((await popover.boundingBox())!.width)).toBe(298);

        // The runner is not running here: the build answers as queued, then as done.
        let checks = 0;
        await page.route('**/sync', (route) => route.fulfill({ status: 202, json: { run: { id: 900001, status: 'queued', step: null } } }));
        await page.route('**/sync/runs/900001', (route) =>
            route.fulfill({ json: { run: { id: 900001, status: ++checks > 1 ? 'succeeded' : 'running', step: null }, refreshedAt: new Date().toISOString() } }),
        );
        await popover.locator('[data-slot="data-status-sync-now"]').click();
        await expect(status).toHaveAttribute('aria-busy', 'true');
        await expect(status.locator('[data-slot="data-status-words"]')).toContainText('Syncing…');
        await expect(status).toHaveAttribute('aria-busy', 'false', { timeout: 15_000 });
        await expect(status.locator('[data-slot="data-status-words"]')).toContainText('Updated just now');
    });
});

test.describe('the search palette', () => {
    test('opens from the pill, `/` and Ctrl+K; finds pages and records, ↑ and ↓ move, Enter opens, Esc closes', async ({ page }) => {
        await open(page, '/');
        const palette = page.getByTestId('search-palette');
        const field = page.getByTestId('search-field');

        await page.getByTestId('search-button').click();
        await expect(palette).toBeVisible();
        await expect(field).toBeFocused();
        await expect(field).toHaveAttribute('placeholder', 'Search members, orders, segments, pages');
        await page.keyboard.press('Escape');
        await expect(palette).toBeHidden();

        await page.locator('body').press('/');
        await expect(field).toBeFocused();
        await page.keyboard.press('Escape');
        await page.locator('body').press('Control+k');
        await expect(field).toBeFocused();

        // A page from one letter's worth of its name, under its menu group.
        await field.fill('Performance');
        const pages = page.getByTestId('search-group-pages');
        await expect(pages.getByRole('option', { name: /^Segment Performance/ })).toContainText('Segments');
        await expect(field).toHaveAttribute('aria-expanded', 'true');

        // Records from the server, each with its kind's tile; the first is selected.
        await field.fill('win');
        const campaigns = page.getByTestId('search-group-campaigns');
        await expect(campaigns.getByRole('option')).toHaveCount(3);
        await expect(campaigns.locator('.id-tile--camp').first()).toBeVisible();
        // An Automation's tile is v1.1's `sync` (Tabler's refresh), not the trigger's bolt.
        await field.fill('birthday');
        const automations = page.getByTestId('search-group-automations');
        await expect(automations.locator('.id-tile--auto svg.tabler-icon-refresh').first()).toBeVisible();
        await expect(automations.locator('.id-tile--auto svg.tabler-icon-bolt')).toHaveCount(0);
        await field.fill('win');
        await expect(campaigns.getByRole('option')).toHaveCount(3);
        const options = page.getByTestId('search-results').getByRole('option');
        await expect(options.first()).toHaveAttribute('aria-selected', 'true');
        await expect(field).toHaveAttribute('aria-activedescendant', (await options.first().getAttribute('id'))!);

        await field.press('ArrowDown');
        await expect(options.nth(1)).toHaveAttribute('aria-selected', 'true');
        await expect(field).toHaveAttribute('aria-activedescendant', (await options.nth(1).getAttribute('id'))!);
        await field.press('ArrowUp');
        await field.press('ArrowUp');
        await expect(options.last()).toHaveAttribute('aria-selected', 'true');

        // Hover selects.
        await options.first().hover();
        await expect(options.first()).toHaveAttribute('aria-selected', 'true');

        const href = (await options.first().getAttribute('href'))!;
        await field.press('Enter');
        await page.waitForURL(`**${href}`);
        await expect(palette).toBeHidden();
    });

    test('heads a group that found more than it shows "Members (5 of N)", and says when nothing is found', async ({ page }) => {
        await open(page, '/');
        await page.getByTestId('search-button').click();
        const field = page.getByTestId('search-field');

        await field.fill('an');
        const members = page.getByTestId('search-group-members');
        await expect(members.getByRole('option')).toHaveCount(5);
        await expect(members.locator('.gs-grp')).toHaveText(/^Members \(5 of [\d,]+\)$/);
        await expect(members.locator('.gs-initials').first()).toHaveText(/^[A-Z]{1,2}$/);

        await field.fill('zzqxv');
        await expect(page.getByTestId('search-empty')).toHaveText('No results for “zzqxv”');
    });
});

test.describe('the notifications', () => {
    /** Every alert unread again for the signed-in person, as before they first opened the panel. */
    async function unreadAll(page: Page): Promise<void> {
        await page.evaluate(async () => {
            const token = decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))!.slice('XSRF-TOKEN='.length));
            await fetch('/notifications/read', {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
                body: JSON.stringify({ ids: [] }),
            });
        });
    }

    test('the bell carries a dot until the panel opens; the panel lists each alert and the work area narrows beside it', async ({ page, isMobile }) => {
        test.skip(isMobile, 'Read state is the person’s: one project marks it.');
        await open(page, '/');
        await unreadAll(page);
        await open(page, '/');
        const bell = page.getByTestId('notifications-button');
        await expect(bell.getByTestId('notifications-dot')).toBeVisible();

        const pane = page.locator('[data-pinned-bar]');
        const wide = (await pane.boundingBox())!;
        // Opening marks the alerts read: wait for it to be saved, or the reload below can beat it.
        const saved = page.waitForResponse((response) => response.url().endsWith('/notifications/read') && response.request().method() === 'POST');
        await bell.click();
        const panel = page.getByTestId('notifications-panel');
        await expect(panel).toBeVisible();
        await expect(panel).toBeFocused();
        await expect(bell).toHaveAttribute('aria-expanded', 'true');
        await expect(bell.getByTestId('notifications-dot')).toHaveCount(0);
        expect(Math.round((await panel.boundingBox())!.width)).toBe(400);

        // Docked: the work area narrows by the panel and the inset beside it (its right edge 416px in), no scrim.
        await expect.poll(async () => Math.round(wide.width - (await pane.boundingBox())!.width)).toBe(408);
        // Search and the data status keep their icons only.
        await expect(page.getByTestId('search-button-word')).toBeHidden();

        const items = panel.getByTestId('notification');

        for (const [title, when] of [
            ['Scheduled send', /^Campaigns, /],
            ['Campaign ends soon', /^Campaigns, /],
            ['WhatsApp template rejected', /^Campaigns, rejected$/],
            ['WhatsApp template waiting for Meta', /^Campaigns, waiting$/],
            ['Voucher near its cap', /^Vouchers, \d+ of \d+$/],
            ['Members slipping', /^Members, as at /],
        ] as const) {
            await expect(items.filter({ hasText: title }).first().locator('.notif-w')).toHaveText(when);
        }

        // Read: the dot stays away on the next page.
        expect((await saved).ok()).toBe(true);
        await page.keyboard.press('Escape');
        await expect(panel).toBeHidden();
        await expect(bell).toBeFocused();
        await expect.poll(async () => (await pane.boundingBox())!.width).toBe(wide.width);
        await open(page, '/');
        await expect(page.getByTestId('notifications-dot')).toHaveCount(0);

        // An alert opens its page and closes the panel.
        await page.getByTestId('notifications-button').click();
        const ending = page.getByTestId('notification').filter({ hasText: 'Campaign ends soon' });
        const href = (await ending.getAttribute('href'))!;
        await ending.click();
        await page.waitForURL(`**${href}`);
        await expect(page.getByTestId('notifications-panel')).toBeHidden();
    });

    test('on a phone, the panel fills the screen less its inset and closes with ×', async ({ page, isMobile }) => {
        test.skip(!isMobile, 'The phone check.');
        // Opening marks read: kept from the server here, so the desktop test's dot is its own.
        await page.route('**/notifications/read', (route) => route.fulfill({ status: 204 }));
        await open(page, '/');
        await page.getByTestId('notifications-button').click();
        const panel = page.getByTestId('notifications-panel');
        await expect(panel).toBeVisible();
        expect(Math.round((await panel.boundingBox())!.width)).toBe(390 - 16);
        await expect(panel.getByTestId('notification').first()).toBeVisible();
        await panel.getByTestId('notifications-close').click();
        await expect(panel).toBeHidden();
    });
});

test.describe('the Search field’s ×', () => {
    test('shows with words in the field, empties it and keeps the focus', async ({ page }) => {
        await open(page, '/');
        await page.getByTestId('search-button').click();
        const field = page.getByTestId('search-field');
        const clear = page.getByTestId('search-clear');

        await expect(clear).toBeHidden();
        await field.fill('win');
        await expect(clear).toBeVisible();
        await expect(clear).toHaveAttribute('aria-label', 'Clear the search');
        await expect(page.getByTestId('search-results')).toBeVisible();

        await clear.click();
        await expect(field).toHaveValue('');
        await expect(field).toBeFocused();
        await expect(clear).toBeHidden();
        await expect(page.getByTestId('search-results')).toBeHidden();
        await expect(page.getByTestId('search-palette')).toBeVisible();
    });
});

type WorkbookBody = {
    title: string;
    about: { label: string; value: string }[];
    cards: { title: string; sections: { columns: string[]; rows: { value: number | string | null }[][] }[] }[];
};

/** The top bar's Export button. */
function exportButton(page: Page) {
    return page.locator('[data-slot="export-button"]');
}

/** Exports the page shown, as `format` in its Current View, and gives the file's name and first bytes. */
async function exportPage(page: Page, format: 'PDF' | 'Excel (.xlsx)'): Promise<{ name: string; head: string }> {
    await exportButton(page).click();
    const popover = page.locator('[data-slot="export-popover"]');
    await popover.getByLabel('Current View').check();
    await popover.getByLabel(format).check();
    const downloaded = page.waitForEvent('download', { timeout: 60_000 });
    await popover.locator('[data-slot="export-go"]').click();
    const download = await downloaded;
    const path = await download.path();
    const { readFileSync } = await import('node:fs');

    return { name: download.suggestedFilename(), head: readFileSync(path).subarray(0, 4).toString('latin1') };
}

test.describe('Export', () => {
    test('opens its popover under the button, its right edge on the button’s: this page only, the view and the format', async ({ page }) => {
        await open(page, '/lifecycle');
        const button = exportButton(page);
        await expect(button).toBeVisible();
        await expect(button).toHaveAttribute('aria-label', 'Export');
        await button.click();

        const popover = page.locator('[data-slot="export-popover"]');
        await expect(popover).toBeVisible();
        await expect(popover.getByRole('heading')).toHaveText('Export');
        await expect(popover).toContainText('This page only');
        await expect(popover.locator('fieldset').first().locator('legend')).toHaveText('View');
        await expect(popover.getByRole('radio')).toHaveCount(4);
        await expect(popover.getByLabel('Current View')).toBeChecked();
        await expect(popover.getByLabel('Default View')).not.toBeChecked();
        await expect(popover).toContainText('Last 28 days, no filters');
        await expect(popover.getByLabel('PDF')).toBeChecked();
        await expect(popover.getByLabel('Excel (.xlsx)')).not.toBeChecked();
        await expect(popover.locator('[data-slot="export-go"]')).toHaveText('Export');

        const at = (await button.boundingBox())!;
        const viewport = page.viewportSize()!;
        // Once it has grown in.
        await expect.poll(async () => (await popover.boundingBox())!.width).toBeCloseTo(Math.min(302, viewport.width - 16), 0);
        const box = (await popover.boundingBox())!;
        expect(box.y).toBeGreaterThanOrEqual(at.y + at.height + 6);

        if (viewport.width >= 768) {
            expect(box.x + box.width).toBeCloseTo(at.x + at.width, 0);
        } else {
            expect(box.x + box.width).toBeLessThanOrEqual(viewport.width - 8 + 0.5);
        }

        await page.keyboard.press('Escape');
        await expect(popover).toBeHidden();
    });

    test('is left out, for someone without Export Members, on a page that lists Members’ personal details (HITL 110)', async ({ page }) => {
        // The server decides from the page's route (`mayExport`, WorkbookExportTest); here the next visit to All Members
        // says so as it would for Support, who sees Members' details but may not export them. The visit is Inertia's, as
        // a document fulfilled by the test would lose its way to the Vite server.
        await open(page, '/members');
        await expect(exportButton(page)).toBeVisible();
        await page.route('**/members?**', async (route) => {
            if (route.request().headers()['x-inertia'] === undefined) {
                return route.continue();
            }

            const response = await route.fetch();
            const json = await response.text();
            expect(json).toContain('"mayExport":true');
            await route.fulfill({ response, body: json.replace('"mayExport":true', '"mayExport":false') });
        });
        const sorted = page.waitForResponse((response) => response.url().includes('/members?') && response.request().headers()['x-inertia'] !== undefined);
        await page.getByTestId('member-tabs').getByTestId('tab-active').click();
        await sorted;
        await expect(page.getByTestId('list-table')).toBeVisible();
        await expect(page.getByTestId('notifications-button')).toBeVisible();
        await expect(exportButton(page)).toHaveCount(0);
    });

    test('is offered on a page that lists Members’ personal details to staff with Export Members', async ({ page }) => {
        await open(page, '/members');
        await expect(exportButton(page)).toBeVisible();
    });

    test('is left out on a page with nothing to export', async ({ page }) => {
        await open(page, '/vouchers/settings');
        await expect(page.getByTestId('notifications-button')).toBeVisible();
        await expect(exportButton(page)).toHaveCount(0);
    });

    test('downloads a figure page as a PDF, and its cards as an Excel workbook, a sheet each', async ({ page }) => {
        test.setTimeout(90_000);
        await open(page, '/lifecycle/active-members?period=28');
        const file = await exportPage(page, 'PDF');

        expect(file.name).toMatch(/\.pdf$/);
        expect(file.head).toBe('%PDF');
        await expect(exportButton(page)).toBeEnabled();

        const sent = page.waitForRequest((request) => request.method() === 'POST' && new URL(request.url()).pathname === '/export/workbook');
        const excel = await exportPage(page, 'Excel (.xlsx)');
        const body = (await sent).postDataJSON() as WorkbookBody;

        expect(excel.head).toBe('PK\u0003\u0004');
        expect(body.cards.length).toBeGreaterThan(1);
        // A KPI card: its figure, as a number.
        const kpi = body.cards.find((card) => card.sections[0].columns[0] === 'Figure')!;
        expect(typeof kpi.sections[0].rows[0][0].value).toBe('number');
        // The trend: a row a point.
        expect(body.cards.some((card) => card.sections.some((section) => section.columns[0] === 'Point' && section.rows.length > 1))).toBe(true);
        // The breakdown: a row a part.
        expect(body.cards.some((card) => card.title.endsWith('Breakdown') && card.sections[0].rows.length > 0)).toBe(true);
        expect(body.about.map((line) => line.label)).toEqual(['Period', 'Compared with', 'As of', 'Exported']);
    });

    test('gives a sheet for each figure card on Member Trends, the funnel, recency and cohorts as well as the KPIs', async ({ page }) => {
        await open(page, '/lifecycle?period=28');
        const sent = page.waitForRequest((request) => request.method() === 'POST' && new URL(request.url()).pathname === '/export/workbook');
        await exportPage(page, 'Excel (.xlsx)');
        const request = await sent;
        const body = request.postDataJSON() as WorkbookBody & { page: string };

        // The page it is of, whose route the server resolves (HITL 110).
        expect(body.page).toBe('/lifecycle');
        const sheet = (title: string) => body.cards.find((card) => card.title === title);
        expect(body.cards.filter((card) => card.sections[0].columns[0] === 'Figure').length).toBe(await page.getByTestId('kpis').locator('.kpi-card').count());

        // The funnel: a section a group, a row a step, its count as a number.
        const funnel = sheet('Acquisition Funnel')!;
        expect(funnel.sections.map((section) => section.title)).toEqual(['Orders', 'Members']);
        expect(funnel.sections[0].rows.map((row) => row[0].value)).toEqual(['Total Orders', 'Member Orders']);
        expect(funnel.sections[0].rows[0][1].value).toBe(Number((await page.getByTestId('funnel-1').innerText()).replace(/,/g, '')));

        // Recency: a row a band, as the table shows them.
        const recency = sheet('Recency Distribution')!;
        expect(recency.sections[0].columns.slice(0, 4)).toEqual(['Band', 'Cadence', 'Members', 'Share']);
        expect(recency.sections[0].rows).toHaveLength(await page.getByTestId('recency-bands').locator('tbody tr').count());

        // Cohorts: the Average, then a row a cohort, Month 1 to 11.
        const cohorts = sheet('Cohort Retention Analysis')!;
        expect(cohorts.sections[0].columns).toHaveLength(13);
        expect(cohorts.sections[0].rows[0][0].value).toBe('Average');
        expect(cohorts.sections[0].rows).toHaveLength(await page.getByTestId('cohorts').locator('tbody tr').count());
    });

    test('downloads a list page as a PDF, and its rows as an Excel workbook', async ({ page }) => {
        test.setTimeout(120_000);
        await open(page, '/transactions');
        const pdf = await exportPage(page, 'PDF');

        expect(pdf.name).toMatch(/\.pdf$/);
        expect(pdf.head).toBe('%PDF');

        await expect(exportButton(page)).toBeEnabled();
        const sent = page.waitForRequest((request) => request.method() === 'POST' && new URL(request.url()).pathname === '/export/workbook');
        const excel = await exportPage(page, 'Excel (.xlsx)');
        const body = (await sent).postDataJSON() as WorkbookBody;

        expect(excel.name).toMatch(/\.xlsx$/);
        expect(excel.head).toBe('PK\u0003\u0004');
        // The rows on this page, under the columns shown, named after the page.
        const list = body.cards.find((card) => card.title === body.title)!;
        const rows = await page.getByTestId('list-table').locator('tbody tr').count();
        expect(list.sections[0].columns).toEqual(await page.getByTestId('list-table').locator('thead th').allInnerTexts().then((heads) => heads.map((head) => head.replace(/[↕↑↓]/g, '').trim())));
        expect(list.sections[0].rows).toHaveLength(rows);
    });
});
