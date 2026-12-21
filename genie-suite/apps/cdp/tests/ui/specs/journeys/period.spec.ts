import type { Locator, Page } from '@playwright/test';
import { expect, open, seeded, test } from '../../fixtures';

/**
 * The shared Period and Compare filter on the CDP's pages (W16, the user's decision: feedback item 2; the Dashboard's
 * since W16a): a Custom Range picked from From and To, and Previous Year with Match By, each in the URL the page's
 * links carry, and kept page to page through the side menu as v1.1 keeps one period for the visit. Read-only.
 */

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

const iso = (day: Date): string => `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, '0')}-${String(day.getDate()).padStart(2, '0')}`;

const daysBefore = (day: Date, count: number): Date => new Date(day.getFullYear(), day.getMonth(), day.getDate() - count);

/** The pill's name for a range of days (`@genie/ui` `rangeText`): "13–23 Oct 2026", "28 Sep – 8 Oct 2026". */
function rangeText(start: Date, end: Date): string {
    const date = (day: Date): string => `${day.getDate()} ${MONTHS[day.getMonth()]} ${day.getFullYear()}`;

    if (start.getFullYear() !== end.getFullYear()) {
        return `${date(start)} – ${date(end)}`;
    }

    return start.getMonth() === end.getMonth() ? `${start.getDate()}–${date(end)}` : `${start.getDate()} ${MONTHS[start.getMonth()]} – ${date(end)}`;
}

/** The page's as-of date, from the bar's "As of 2 Nov 2026". */
async function asOf(page: Page): Promise<Date> {
    const text = (await page.getByTestId('period-picker').locator('.filter-bar-note--end').innerText()).replace(/^As of /, '');
    const [day, month, year] = text.split(' ');

    return new Date(Number(year), MONTHS.indexOf(month), Number(day));
}

/** The page's path and its params, in any order. */
function address(page: Page): { path: string; params: Record<string, string> } {
    const url = new URL(page.url());

    return { path: url.pathname, params: Object.fromEntries(url.searchParams) };
}

/** The bar's Period and Compare pills' names (the page's own pills, such as Outlets, follow them). */
function pills(page: Page): Promise<string[]> {
    return page.getByTestId('period-picker').locator('.filter-pill-label').allInnerTexts().then((names) => names.slice(0, 2));
}

/** Pick a day in the open calendar, by its month and year lists. */
async function pickDay(popover: Locator, day: Date): Promise<void> {
    const calendar = popover.locator('.filter-cal');
    await calendar.getByRole('combobox', { name: 'Year' }).selectOption(String(day.getFullYear()));
    await calendar.getByRole('combobox', { name: 'Month' }).selectOption(String(day.getMonth()));
    await calendar.locator(`[data-day="${iso(day)}"]`).click();
}

test('a Custom Range picked from From and To shows on the pill, in the URL and in the cards\' links', async ({ page }) => {
    await open(page, '/lifecycle');
    const bar = page.getByTestId('period-picker');
    const today = await asOf(page);
    const from = daysBefore(today, 20);
    const to = daysBefore(today, 10);

    await bar.locator('.filter-pill-trigger').first().click();
    const popover = page.locator('.filter-period');
    // Custom Range opens From's calendar; a day picked there closes it.
    await popover.getByRole('button', { name: 'Custom Range' }).click();
    await pickDay(popover, from);
    await popover.locator('.filter-date-input').nth(1).click();
    await pickDay(popover, to);
    await expect(popover.locator('.filter-opt.is-sel')).toHaveText('Custom Range');
    await popover.getByRole('button', { name: 'Apply' }).click();

    const token = `${iso(from)}..${iso(to)}`;
    await expect.poll(() => address(page)).toEqual({ path: '/lifecycle', params: { period: token } });
    // Eleven days back by whole weeks or just before: Match By moves them, so the pill names it.
    await expect.poll(() => pills(page)).toEqual([rangeText(from, to), 'Previous Period (Day of Week)']);
    // Away from the default, the pill turns on, with an x back to the last 28 days.
    await expect(bar.locator('.filter-pill').first()).toHaveClass(/is-on/);
    await expect(page.getByTestId('kpi-active')).toHaveAttribute('href', `/lifecycle/active-members?period=${encodeURIComponent(token)}`);

    // Its figure page reads the same dates.
    await page.getByTestId('kpi-active').click();
    await expect(page).toHaveURL(/\/lifecycle\/active-members\?period=/);
    await expect(page.getByTestId('period-picker').locator('.filter-pill-label').first()).toHaveText(rangeText(from, to));

    await page.getByTestId('period-picker').getByRole('button', { name: 'Clear the Period filter' }).click();
    await expect(page).toHaveURL(/\/lifecycle\/active-members$/);
    await expect(page.getByTestId('period-picker').locator('.filter-pill-label').first()).toHaveText('Last 28 Days');
});

test('Previous Year compares the same 28 days last year, matched by Exact Date, kept page to page through the side menu', async ({ page }) => {
    await open(page, '/lifecycle');
    const bar = page.getByTestId('period-picker');

    await bar.locator('.filter-pill-trigger').nth(1).click();
    const popover = page.locator('.filter-compare');
    await popover.getByRole('button', { name: 'Previous Year' }).click();

    await expect.poll(() => address(page)).toEqual({ path: '/lifecycle', params: { compare: 'year' } });
    await expect.poll(() => pills(page)).toEqual(['Last 28 Days', 'Previous Year (Day of Week)']);
    await expect(page.getByTestId('kpi-against').first()).toContainText('vs same 28 days last year');

    // Previous Year moves with Match By, so the popover stays open on it, each choice with its dates.
    const match = popover.getByRole('radiogroup', { name: 'Match By' });
    await expect(match.locator('label')).toHaveText([/Day of Week \(.+\)$/, /Exact Date \(.+\)$/]);
    await match.getByRole('radio').nth(1).check();
    await expect.poll(() => address(page)).toEqual({ path: '/lifecycle', params: { compare: 'year', align: 'date' } });
    await expect(bar.locator('.filter-pill-label').nth(1)).toHaveText('Previous Year (Exact Date)');
    await page.keyboard.press('Escape');

    // Through a page with no period, then to another period page: the side menu keeps the period and the comparison.
    const rail = page.locator('[data-sidebar="sidebar"]').first();
    await rail.locator('[data-test="rail-page-members"]').click();
    await expect(page).toHaveURL(/\/members$/);
    await rail.locator('[data-test="rail-group-orders"]').click();
    await rail.locator('[data-test="rail-page-contribution"]').click();

    await expect.poll(() => address(page)).toEqual({ path: '/orders/contribution', params: { compare: 'year', align: 'date' } });
    await expect.poll(() => pills(page)).toEqual(['Last 28 Days', 'Previous Year (Exact Date)']);
});

test('a Custom Range set against another rides each page\'s own links, and its caption, key and column name the dates compared', async ({ page }) => {
    test.setTimeout(120_000);
    await open(page, '/loyalty/analytics');
    const today = await asOf(page);
    const [from, to] = [daysBefore(today, 20), daysBefore(today, 10)];
    const [compareFrom, compareTo] = [daysBefore(today, 31), daysBefore(today, 21)];
    const period = { period: `${iso(from)}..${iso(to)}`, compare: `${iso(compareFrom)}..${iso(compareTo)}` };
    const search = `?${new URLSearchParams(period)}`;
    const compared = rangeText(compareFrom, compareTo);
    const paramsOf = async (link: Locator): Promise<Record<string, string>> => Object.fromEntries(new URL((await link.getAttribute('href'))!, 'http://cdp.invalid').searchParams);

    // Followed: a Points In and Out row opens its figure page over both ranges, named on its caption, key and column; Back keeps them.
    await open(page, `/loyalty/analytics${search}`);
    await page.getByTestId('flow-link-issued').click();
    await expect.poll(() => address(page)).toEqual({ path: '/loyalty/performance/points-issued', params: period });
    await expect(page.getByTestId('period-picker').locator('.filter-pill-label').first()).toHaveText(rangeText(from, to));
    await expect(page.getByTestId('measure-against')).toHaveText(`vs ${compared}`);
    await expect(page.getByTestId('measure-trend').getByTestId('trend-legend')).toContainText(compared);
    await page.getByTestId('page-back').click();
    await expect.poll(() => address(page)).toEqual({ path: '/loyalty/analytics', params: period });

    // A table's column for the comparison is "Comparison" for a custom range (Guidelines §8.2), not "Previous Period".
    await open(page, `/lifecycle/acquisition-funnel${search}`);
    const head = page.locator('thead', { hasText: 'This Period' }).first();
    await expect(head).toContainText('Comparison');
    await expect(head).not.toContainText('Previous Period');

    // Each page's own links, each page opened cold: with the tab's trail cleared, Back is the page's own link, not the way the test came.
    const links: [string, (page: Page) => Locator][] = [
        ['/lifecycle', (p) => p.locator('a.panel-link', { hasText: 'Acquisition Funnel' })],
        ['/lifecycle', (p) => p.locator('a.panel-link', { hasText: 'Recency Distribution' })],
        ['/lifecycle/acquisition-funnel', (p) => p.getByTestId('page-back')],
        ['/lifecycle/recency', (p) => p.getByTestId('page-back')],
        ['/referrals', (p) => p.getByTestId('kpis').locator('a.kpi-card').first()],
        ['/referrals', (p) => p.getByTestId('funnel-link-1')],
        ['/referrals/performance/invites-sent', (p) => p.getByTestId('page-back')],
        ['/loyalty/analytics', (p) => p.getByTestId('kpis').locator('a.kpi-card').first()],
        ['/loyalty/analytics', (p) => p.locator('[data-test^="tier-link-"]').first()],
        ['/loyalty/performance/points-used', (p) => p.getByTestId('page-back')],
        ['/vouchers/performance', (p) => p.getByTestId('kpis').locator('a.kpi-card').first()],
        ['/vouchers/performance/vouchers-used', (p) => p.getByTestId('page-back')],
        ['/campaigns/performance', (p) => p.getByTestId('kpis').locator('a.kpi-card').first()],
        ['/campaigns/performance/members-messaged', (p) => p.getByTestId('page-back')],
        ['/transactions', (p) => p.getByTestId('export')],
    ];

    const openCold = async (path: string): Promise<void> => {
        await page.evaluate(() => window.sessionStorage.removeItem('cdp-trail'));
        await open(page, path);
    };

    for (const [path, link] of links) {
        await openCold(`${path}${search}`);
        expect(await paramsOf(link(page)), path).toEqual(expect.objectContaining(period));
    }

    // A tier's page goes back to Loyalty Performance over them too.
    await open(page, `/loyalty/analytics${search}`);
    const tier = new URL((await page.locator('[data-test^="tier-link-"]').first().getAttribute('href'))!, 'http://cdp.invalid').pathname;
    await openCold(`${tier}${search}`);
    expect(await paramsOf(page.getByTestId('page-back'))).toEqual(period);
    expect(await paramsOf(page.getByTestId('page-trail-list'))).toEqual(period);
});

test('a page\'s links to a record\'s page or a list with a period carry the dates it shows: Home\'s rows, Open Segment, All Vouchers, Points to voucher', async ({ page }) => {
    test.setTimeout(120_000);
    await open(page, '/lifecycle');
    const today = await asOf(page);
    const period = { period: `${iso(daysBefore(today, 20))}..${iso(daysBefore(today, 10))}`, compare: `${iso(daysBefore(today, 31))}..${iso(daysBefore(today, 21))}`, align: 'date' };
    const search = `?${new URLSearchParams(period)}`;
    const pathOf = (href: string): string => new URL(href, 'http://cdp.invalid').pathname;
    // The links that open another page with a period, not a builder (Save as Segment) or a settings page.
    const periodLink = /^\/(vouchers(\/\d+|\/performance)?|rewards|segments\/\d+)$/;
    const hrefsOf = async (links: Locator): Promise<string[]> => (await Promise.all((await links.all()).map((link) => link.getAttribute('href')))).filter((href): href is string => href !== null && periodLink.test(pathOf(href)));

    // A Voucher and a Segment the seed has, and a Voucher opened so Home's Jump Back In lists one.
    await open(page, '/vouchers');
    const voucher = (await hrefsOf(page.locator('a[data-test^="voucher-"]'))).map(pathOf).find((path) => /^\/vouchers\/\d+$/.test(path))!;
    // Recency's Lapsing and Dormant open their Prebuilt Segments, from the band's drawer.
    const bandSegment = async (): Promise<Locator> => {
        await page.getByTestId('open-band-lapsing').click();
        await expect(page.getByTestId('band-segment')).toBeVisible();

        return page.getByTestId('band-segment');
    };
    await open(page, '/lifecycle/recency');
    const segment = (await hrefsOf(await bandSegment())).map(pathOf)[0];
    expect([voucher, segment]).toEqual([expect.stringMatching(/^\/vouchers\/\d+$/), expect.stringMatching(/^\/segments\/\d+$/)]);
    await open(page, voucher);

    // Each page, the links on it, and what opens them first: Recency's Segment is in a band's drawer.
    const links: [string, string, (() => Promise<unknown>)?][] = [
        ['/', '[data-test="event-row"]'],
        ['/', '[data-test="recent-row"]'],
        ['/lifecycle/recency', '[data-test="band-segment"]', bandSegment],
        ['/loyalty/performance/points-used', '[data-test="measure-breakdown"] a'],
        ['/vouchers', 'a[data-test^="voucher-"]'],
        ['/vouchers/performance', '[data-test="all-vouchers"]'],
        [voucher, '[data-test="page-back"], [data-test="page-trail-list"], [data-test="voucher-type-link"]'],
        [`${voucher}?tab=terms&`, '[data-test="page-back"], [data-test="page-trail-list"]'],
        [segment, '[data-test="members-link"]'],
    ];

    for (const [path, css, first] of links) {
        await page.evaluate(() => window.sessionStorage.removeItem('cdp-trail'));
        await open(page, path.endsWith('&') ? `${path}${search.slice(1)}` : `${path}${search}`);
        await first?.();
        const hrefs = await hrefsOf(page.locator(css));

        expect(hrefs.length, `${path} ${css}`).toBeGreaterThan(0);

        for (const href of hrefs) {
            expect(Object.fromEntries(new URL(href, 'http://cdp.invalid').searchParams), `${path} ${css}: ${href}`).toEqual(expect.objectContaining(period));
        }
    }
});

test('a Custom Range picked on a period page stays for the tab: a page without a period opens period pages on it', async ({ page }) => {
    await open(page, '/lifecycle');
    const today = await asOf(page);
    const [from, to] = [daysBefore(today, 20), daysBefore(today, 10)];
    const token = `${iso(from)}..${iso(to)}`;

    const popover = page.locator('.filter-period');
    await page.getByTestId('period-picker').locator('.filter-pill-trigger').first().click();
    await popover.getByRole('button', { name: 'Custom Range' }).click();
    await pickDay(popover, from);
    await popover.locator('.filter-date-input').nth(1).click();
    await pickDay(popover, to);
    await popover.getByRole('button', { name: 'Apply' }).click();
    await expect.poll(() => address(page)).toEqual({ path: '/lifecycle', params: { period: token } });

    // The side menu to Loyalty Rules, a page with no period; its Points-to-voucher row opens Points-to-voucher on the range.
    const rail = page.locator('[data-sidebar="sidebar"]').first();
    await rail.locator('[data-test="rail-group-loyalty"]').click();
    await rail.locator('[data-test="rail-page-loyalty-rules"]').click();
    await expect(page).toHaveURL(/\/loyalty$/);
    await page.getByTestId('rewards-link').click();
    await expect.poll(() => address(page)).toEqual({ path: '/rewards', params: { period: token } });
    await expect(page.getByTestId('period-picker').locator('.filter-pill-label').first()).toHaveText(rangeText(from, to));

    // Other pages without a period: their links to a Segment, a Voucher, a tier and their Back to a list keep the range too.
    const paramsOf = async (link: Locator): Promise<Record<string, string>> => Object.fromEntries(new URL((await link.first().getAttribute('href'))!, 'http://cdp.invalid').searchParams);
    const links: [string, string][] = [
        [`/campaigns/${seeded().campaignSent}`, '[data-test="segment-link"]'],
        ['/segments/library', `[data-test="segment-${seeded().segment}"]`],
        [`/members/${seeded().member}`, 'a[href^="/loyalty/tiers/"]'],
        ['/vouchers/settings', '[data-test="page-back"]'],
        [`/rewards/${seeded().reward}`, '[data-test="reward-voucher"]'],
    ];

    for (const [path, css] of links) {
        // Opened cold, so Back is the page's own, not the step before.
        await page.evaluate(() => window.sessionStorage.removeItem('cdp-trail'));
        await open(page, path);
        expect(await paramsOf(page.locator(css)), `${path} ${css}`).toEqual({ period: token });
    }
});
