import type { Page } from '@playwright/test';
import { expect, open, protoUrl, test } from '../fixtures';

/**
 * Member Trends' figure pages (HITL 3 group A, A2; HITL 55) against the prototype's: the lines Compare with offers,
 * the breakdown's tabs and each tab's columns; and the ways in, from Member Trends' cards and Active Members' Movement.
 */
const PAGES = ['members-total', 'new-members', 'active-members', 'active-rate', 'second-order-rate', 'lapsing', 'came-back', 'went-quiet'];

/** Each element's words, without a sortable header's arrow. */
const texts = async (page: Page, selector: string): Promise<string[]> =>
    (await page.locator(selector).allInnerTexts()).map((text) => text.replace(/[↑↓↕]/g, '').trim());

/** HITL 55: Members never leave (ADR-043), so nothing is left to draw. */
const DROPPED = ['Became Inactive or Anonymised'];

/** The prototype's tabs; its sortable headers are `data-i` buttons too, without `aria-pressed`. */
const PROTO_TABS = 'button[data-i][aria-pressed]';

for (const slug of PAGES) {
    test(`${slug} offers the prototype's compare lines, tabs and columns`, async ({ page, proto }) => {
        await open(page, `/lifecycle/${slug}?period=91`);
        await proto.goto(protoUrl(`${slug}.html`));

        const lines = (await texts(proto, 'label.tp-ck')).filter((line) => !DROPPED.includes(line));
        // allInnerTexts does not wait: the count does, so a slow first page is not read empty.
        await expect(page.locator('[data-test^="compare-with-"]')).toHaveCount(lines.length);
        expect(await texts(page, '[data-test^="compare-with-"]')).toEqual(lines);

        const tabs = await texts(proto, PROTO_TABS);
        expect(await texts(page, '[data-test="measure-breakdown"] .seg-switch button')).toEqual(tabs.length > 1 ? tabs : []);

        for (const [index, tab] of (tabs.length > 0 ? tabs : ['']).entries()) {
            if (tab) {
                await proto.locator(PROTO_TABS).nth(index).click();
                await page.locator('[data-test="measure-breakdown"] .seg-switch button').nth(index).click();
            }

            const headers = await texts(proto, 'table th');
            // A page whose dates have no period before leaves out Previous Period and Change, as the prototype does with Compare off.
            const compared = (await page.locator('[data-test="measure-breakdown"] th').count()) === headers.length;
            const expected = compared ? headers : headers.filter((header) => !['Previous Period', 'Change'].includes(header));
            expect(await texts(page, '[data-test="measure-breakdown"] th'), `${slug} ${tab} columns`).toEqual(expected);
        }
    });
}

test("Member Trends' cards open their figure's page for the same dates", async ({ page }) => {
    await open(page, '/lifecycle?period=91');

    for (const [card, slug] of [
        ['active', 'active-members'],
        ['active-rate', 'active-rate'],
        ['new', 'new-members'],
        ['second-order', 'second-order-rate'],
        ['lapsing', 'lapsing'],
        ['total', 'members-total'],
    ]) {
        await expect(page.getByTestId(`kpi-${card}`)).toHaveAttribute('href', new RegExp(`/lifecycle/${slug}\\?period=91$`));
    }
});

test("Active Members' Movement opens the pages of its moves, for the same dates", async ({ page }) => {
    await open(page, '/lifecycle/active-members?period=91');
    const card = page.getByTestId('measure-breakdown');
    await card.locator('.seg-switch button', { hasText: 'Movement' }).click();

    for (const [row, slug] of [
        ['new', 'new-members'],
        ['back', 'came-back'],
        ['quiet', 'went-quiet'],
    ]) {
        await expect(card.getByTestId(`breakdown-${row}`).locator('a')).toHaveAttribute('href', new RegExp(`/lifecycle/${slug}\\?period=91$`));
    }

    await expect(card.getByTestId('breakdown-start').locator('a')).toHaveCount(0);
});

test("the Acquisition Funnel ends with App Users, and its Members group ranks App Use as the prototype's does (HITL 14)", async ({ page, proto }) => {
    await open(page, '/lifecycle/acquisition-funnel?period=91');
    await proto.goto(protoUrl('acquisition-funnel.html'));

    const steps = (await texts(page, '[data-test="funnel-group-people"] .step-funnel-head .tip-label, [data-test="funnel-group-people"] .step-funnel-head > span:first-child')).filter(Boolean);
    expect(steps.some((step) => step.startsWith('App Users'))).toBe(true);

    for (const [group, index] of [
        ['people', 1],
        ['orders', 0],
    ] as const) {
        await proto.locator('#fnav .rf-g.pk').nth(index).click();
        await page.getByTestId(`funnel-group-${group}`).click();
        await expect(page.getByTestId(`funnel-group-${group}`)).toHaveAttribute('aria-pressed', 'true');

        const title = (await texts(proto, '#brkTitle'))[0];
        await expect(page.getByTestId('rate-rank').locator('h2').first()).toHaveText(title);

        const headers = await texts(proto, '#brk th');
        const compared = (await page.locator('[data-test="rate-rank"] th').count()) === headers.length;
        const expected = compared ? headers : headers.filter((header) => !['Previous Period', 'Change'].includes(header));
        expect(await texts(page, '[data-test="rate-rank"] th'), `${group} columns`).toEqual(expected);
    }
});

test("the Second-Order Rate card draws its spark, and a flow whose period before starts ahead of the data says so (v1.1 period-copy)", async ({ page }) => {
    await open(page, '/lifecycle?period=28');
    await expect(page.getByTestId('kpi-second-order').locator('.kpi-card-spark')).toHaveCount(1);

    // The seed's orders go back about 18 months, so a year's period before starts before the first: a flow has no
    // change, and its line names the day the data starts.
    await open(page, '/lifecycle?period=364');
    const card = page.getByTestId('kpi-new');
    await expect(card.getByTestId('kpi-change')).toHaveCount(0);
    await expect(card.getByTestId('kpi-against')).toHaveText(/^(Data from .+ only|No data for .+)$/);
});

test('Cohort Retention: a cell shows the dark tooltip and outlines its calendar month down the diagonal (v1.1)', async ({ page, isMobile }) => {
    test.skip(isMobile, 'Hover');
    await open(page, '/lifecycle');
    const table = page.getByTestId('cohorts');
    const cell = table.locator('tbody tr:not([data-test="cohort-average"]) td.cohort-cell:not(:empty)').nth(3);
    // Scroll first and let it settle: the tooltip hides on scroll, as v1.1's does.
    await cell.scrollIntoViewIfNeeded();
    await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await cell.hover();

    const tip = page.getByTestId('cohort-tip');
    await expect(tip).toBeVisible();
    await expect(tip).toContainText(/Month \d+ \(/);
    await expect(tip).toContainText(/\d+(\.\d)?% \([\d,]+ of [\d,]+\)/);
    expect(await tip.evaluate((element) => getComputedStyle(element).color)).not.toBe('rgb(0, 0, 0)');
    expect(await table.locator('td.is-diag').count()).toBeGreaterThanOrEqual(1);
    await expect(cell).toHaveClass(/is-diag/);

    await page.mouse.move(0, 0);
    await expect(tip).toHaveCount(0);
    await expect(table.locator('td.is-diag')).toHaveCount(0);

    // The newest cohort's Month 1 is not finished: an empty cell that says so.
    const accruing = table.getByTestId('cohort-accruing');

    if ((await accruing.count()) > 0) {
        await accruing.scrollIntoViewIfNeeded();
        await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        await accruing.hover();
        await expect(tip).toContainText('Month not finished');
    }
});

test("a Recency Distribution band opens its drawer as the prototype's: the figures and sections, on the page's dates, closed by Esc (v1.1 gaps W20)", async ({ page, proto }) => {
    await proto.goto(protoUrl('lifecycle.html'));
    await proto.locator('[aria-label="Open Lapsing members"]').click();
    const protoDrawer = proto.locator('#drawer');
    await expect(protoDrawer).toBeVisible();

    await open(page, '/lifecycle');
    const card = page.getByTestId('recency-bands');
    // The name is the row's button, above the card's link to Recency.
    const reply = page.waitForResponse((response) => response.url().includes('/lifecycle/recency/bands/lapsing'));
    await card.getByRole('button', { name: 'Open Lapsing Members' }).click();
    expect((await reply).status()).toBe(200);
    await expect(page).toHaveURL(/\/lifecycle$/);

    const drawer = page.getByTestId('band-drawer');
    await expect(drawer.getByTestId('band-figures')).toBeVisible();
    await expect(drawer.getByRole('heading', { level: 2 })).toHaveText('Lapsing');
    await expect(drawer).toContainText('2× to 3× their usual gap');
    expect(await texts(page, '[data-test="band-drawer"] .rch-fig span')).toEqual(await texts(proto, '#drawer .dstats .dl'));
    // The sections in the prototype's order; By Tier only with the programme's tiers.
    const sections = await texts(page, '[data-test="band-drawer"] .rch-sec h3');
    expect(sections).toEqual((await texts(proto, '#drawer .dsec-h b')).filter((title) => title !== 'Members by Tier' || sections.includes(title)));
    // The figures are the row's: its Members on the last day, and their share of the four bands.
    const row = card.getByTestId('band-lapsing');
    await expect(drawer.getByTestId('band-members').locator('b')).toHaveText((await row.getByTestId('members').textContent())!.trim());
    await expect(drawer.getByTestId('band-share').locator('b')).toHaveText((await row.locator('td').nth(3).textContent())!.trim());
    await expect(drawer.getByTestId('band-view')).toHaveAttribute('href', '/members?filter%5Bstage%5D=lapsing');

    // Share draws the band alone.
    await drawer.getByTestId('band-mode').getByRole('button', { name: 'Share' }).click();
    await expect(drawer.locator('.trend-line')).toHaveCount(1);
    await expect(drawer.getByTestId('trend-legend')).toHaveText('Lapsing (share of all members)');

    await page.keyboard.press('Escape');
    await expect(drawer).toHaveCount(0);

    // Anywhere on a row opens its band, and the drawer follows the dates.
    await open(page, '/lifecycle?period=91');
    const dormant = page.waitForRequest((request) => request.url().includes('/lifecycle/recency/bands/dormant?period=91'));
    await card.getByTestId('band-dormant').getByTestId('members').click();
    await dormant;
    await expect(page.getByTestId('band-drawer').getByRole('heading', { level: 2 })).toHaveText('Dormant');
    await expect(page).toHaveURL(/\/lifecycle\?period=91$/);
});
