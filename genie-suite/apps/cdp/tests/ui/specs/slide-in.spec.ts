import AxeBuilder from '@axe-core/playwright';
import type { Page } from '@playwright/test';
import { expect, open, seeded, test } from '../fixtures';

/**
 * Record slide-ins (CDP hi-fi v1.0 `slidein.js` `recordSlide`): a row naming a Member, an order, a Segment or a Voucher
 * opens the record's own page in a 400 wide slide-in, under a header with its name, Open Full Page and Close. The
 * list's URL names the record open over it, so Back closes it and a reload opens it again.
 */
const sheet = (page: Page) => page.getByTestId('record-slide-in');
const frame = (page: Page) => page.frameLocator('[data-test="record-frame"]');
const title = (page: Page) => page.getByTestId('record-slide-in-title');

/** The slide-in has its page: the frame's record has said its name. */
async function loaded(page: Page): Promise<void> {
    await expect(sheet(page)).toBeVisible();
    await expect(sheet(page).locator('.rec-loading')).toHaveCount(0, { timeout: 15_000 });
}

test('a row opens its record in the slide-in, and Back, a reload and Close keep to the URL', async ({ page }) => {
    await open(page, '/members');
    const row = page.locator('[data-test="list-table"] tbody tr').first();
    const phone = (await row.locator('td').nth(1).textContent())!.trim();

    // The row, not its link: the row's click opens it too.
    await row.locator('td').nth(2).click();
    await loaded(page);
    await expect(page).toHaveURL(/[?&]preview=member%3A[0-9a-f-]{36}/);
    await expect(title(page)).toHaveText(phone);

    // The page itself, without the sidebar or top bar; its own heading's name is the slide-in's.
    await expect(frame(page).getByTestId('member-joined-link')).toBeVisible();
    await expect(frame(page).locator('[data-sidebar="sidebar"]')).toHaveCount(0);
    await expect(frame(page).getByTestId('member-heading')).toHaveText(phone);
    await expect(frame(page).getByTestId('member-heading')).toHaveCSS('position', 'absolute');

    // At the prototype's size: 400 wide, 8px in from the window's edges, or the window less 16px on a phone.
    const box = (await sheet(page).boundingBox())!;
    const viewport = page.viewportSize()!;
    expect(box.width).toBe(Math.min(400, viewport.width - 16));
    expect(viewport.width - (box.x + box.width)).toBe(8);

    await page.reload();
    await page.waitForLoadState('networkidle');
    await loaded(page);
    await expect(title(page)).toHaveText(phone);

    await page.goBack();
    await expect(sheet(page)).toHaveCount(0);
    await expect(page).toHaveURL(/\/members$/);
    await page.goForward();
    await loaded(page);

    await page.getByTestId('record-close').click();
    await expect(sheet(page)).toHaveCount(0);
    await expect(page).not.toHaveURL(/preview=/);
});

test('the name link opens the slide-in, and focus goes back to it on close', async ({ page }) => {
    await open(page, '/vouchers');
    const link = page.locator('[data-test="list-table"] tbody tr').first().locator('a[href^="/vouchers/"]');
    const name = (await link.textContent())!.trim();

    await link.click();
    await loaded(page);
    await expect(title(page)).toHaveText(name);
    await expect(frame(page).getByTestId('voucher-name')).toHaveText(name);

    await page.keyboard.press('Escape');
    await expect(sheet(page)).toHaveCount(0);
    await expect(link).toBeFocused();
});

test('Escape in the record closes the slide-in; a visit within it stays, and Open Full Page goes to the page', async ({ page }) => {
    const { member } = seeded();
    await open(page, `/members?preview=member:${member}`);
    await loaded(page);

    // A tab in the page is a visit within it: the slide-in stays on the record.
    await frame(page).getByRole('tab', { name: 'Orders' }).click();
    await expect(frame(page).getByTestId('orders')).toBeVisible();
    await expect(page).toHaveURL(new RegExp(`preview=member%3A${member}`));

    const full = page.getByTestId('record-full-page');
    await expect(full).toHaveAttribute('href', new RegExp(`^/members/${member}`));
    await expect(full).not.toHaveAttribute('href', /embed/);

    await frame(page).getByTestId('kpis').click();
    await page.keyboard.press('Escape');
    await expect(sheet(page)).toHaveCount(0);

    await page.goBack();
    await loaded(page);
    await full.click();
    await expect(page).toHaveURL(new RegExp(`/members/${member}`));
    await expect(sheet(page)).toHaveCount(0);
    await expect(page.getByTestId('page-trail-kind')).toHaveText('Member');
    await expect(page.getByTestId('member-heading')).toBeVisible();
});

test("the title bar shows the record's tile before its name, a Member's initials (v1.1 `slidein.js`)", async ({ page }) => {
    const { segment, member } = seeded();
    await open(page, `/segments/library?preview=segment:${segment}`);
    await loaded(page);
    const tile = page.getByTestId('record-slide-in-tile');
    await expect(tile).toHaveClass(/id-tile--seg/);
    await expect(tile.locator('svg')).toHaveCount(1);
    const box = (await tile.boundingBox())!;
    expect(box.width).toBe(26);
    expect((await title(page).boundingBox())!.x - (box.x + box.width)).toBe(10);

    await open(page, `/members?preview=member:${member}`);
    await loaded(page);
    await expect(tile).toHaveClass(/id-tile--grey/);
    await expect(tile).toHaveText(/^[A-Z]{1,2}$/);
});

test("a record's tabs stay at the top of the frame, and its tables scroll in their cards (v1.1 `html.embed`)", async ({ page }) => {
    const { member } = seeded();
    await open(page, `/members?preview=member:${member}`);
    await loaded(page);
    const inner = page.frames().find((one) => one.name() === 'cdp-record')!;
    const pinned = await inner.evaluate(() => {
        window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' });

        return { scrolled: window.scrollY, tabs: document.querySelector('[role="tablist"]')!.getBoundingClientRect().top };
    });

    expect(pinned.scrolled, 'the record scrolls').toBeGreaterThan(0);
    expect(pinned.tabs, 'the tabs, 8px from the top').toBeCloseTo(8, 0);

    await frame(page).getByRole('tab', { name: 'Orders' }).click();
    await expect(frame(page).getByTestId('orders')).toBeVisible();
    const cell = await inner.evaluate(() => getComputedStyle(document.querySelector('.data-tbl-wrap .data-tbl tbody td')!).position);
    expect(cell, "a table's first column is pinned").toBe('sticky');
});

test('a record linked in the slide-in moves it there, and Back moves it back', async ({ page }) => {
    const { member, order } = seeded();
    await open(page, `/transactions?preview=order:${order}`);
    await loaded(page);
    const orderNo = (await title(page).textContent())!.trim();

    await frame(page).getByTestId('member-link').click();
    await expect(page).toHaveURL(new RegExp(`preview=member%3A${member}`));
    await loaded(page);
    await expect(frame(page).getByTestId('member-joined-link')).toBeVisible();

    await page.goBack();
    await loaded(page);
    await expect(title(page)).toHaveText(orderNo);
});

test('a page that is not a record goes to the window and closes the slide-in', async ({ page }) => {
    const { segment } = seeded();
    await open(page, `/segments/library?preview=segment:${segment}`);
    await loaded(page);

    await frame(page).getByTestId('edit-rule').click();
    await expect(page).toHaveURL(new RegExp(`/segments/${segment}/edit`));
    await expect(sheet(page)).toHaveCount(0);
});

test("a tier's row on Loyalty Performance opens its page in the slide-in, and Open Full Page goes to it (HITL 3 group C, C1)", async ({ page }) => {
    await open(page, '/loyalty/analytics');
    const link = page.getByTestId('tier-link-GOLD');
    await expect(link).toHaveText('Gold');

    // The row, not its link: the row's click opens it too.
    await page.getByTestId('tier-GOLD').locator('td').last().click();
    await loaded(page);
    await expect(page).toHaveURL(/[?&]preview=tier%3AGOLD/);
    await expect(title(page)).toHaveText('Gold');
    await expect(frame(page).getByTestId('tier-name')).toHaveText('Gold');
    await expect(frame(page).getByTestId('tier-trend')).toBeVisible();
    await expect(frame(page).getByTestId('tier-row-qualifies')).toContainText('1,500 points a year');

    const inner = page.frames().find((one) => one.name() === 'cdp-record')!;
    const overflow = await inner.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect.soft(overflow, 'pixels the tier page is wider than its slide-in').toBeLessThanOrEqual(0);

    await page.getByTestId('record-full-page').click();
    await expect(page).toHaveURL(/\/loyalty\/tiers\/GOLD/);
    await expect(sheet(page)).toHaveCount(0);
    await expect(page.getByTestId('tier-members')).toBeVisible();
    await expect(page.getByTestId('tier-segment')).toBeVisible();
});

/** Each record at 400 wide in its slide-in keeps the page rules: no sideways scroll, every control named. */
for (const [kind, list] of [
    ['member', '/members'],
    ['order', '/transactions'],
    ['segment', '/segments/library'],
    ['voucher', '/vouchers'],
] as const) {
    test(`a ${kind} in its slide-in keeps the page rules`, async ({ page }) => {
        await open(page, `${list}?preview=${kind}:${seeded()[kind]}`);
        await loaded(page);

        const inner = page.frames().find((one) => one.name() === 'cdp-record')!;
        const overflow = await inner.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect.soft(overflow, 'pixels the record is wider than its slide-in').toBeLessThanOrEqual(0);

        // The sweeps' rules: names for every control, in the slide-in's header and the page in its frame.
        const axe = await new AxeBuilder({ page })
            .include('[data-test="record-slide-in"]')
            .withRules(['label', 'button-name', 'link-name', 'aria-input-field-name', 'select-name', 'frame-title', 'aria-dialog-name'])
            .analyze();
        expect.soft(axe.violations.map((violation) => `${violation.id}: ${violation.nodes.map((node) => node.html.slice(0, 160)).join(' | ')}`)).toEqual([]);
    });
}

/** An order's facts in its slide-in are label and value rows, the label in a 128 wide column it wraps in (v1.1 `html.embed .pfgrid`, C93). */
test("an order's facts in its slide-in are rows with a 128 wide label column that never runs into the value", async ({ page }) => {
    await open(page, `/transactions?preview=order:${seeded().order}`);
    await loaded(page);

    const facts = frame(page).locator('.detail-facts > div');
    await expect(facts.first()).toBeVisible();
    const rows = await facts.evaluateAll((divs) =>
        divs.map((div) => {
            const label = div.querySelector('dt')!.getBoundingClientRect();
            const value = div.querySelector('dd')!.getBoundingClientRect();

            return { column: getComputedStyle(div).gridTemplateColumns.split(' ')[0], labelRight: label.right, valueLeft: value.left, wraps: getComputedStyle(div.querySelector('dt')!).overflowWrap };
        }),
    );

    expect(rows.length).toBeGreaterThan(0);

    for (const row of rows) {
        expect.soft(row.column, 'the label column').toBe('128px');
        expect.soft(row.labelRight, 'the label ends before its value').toBeLessThanOrEqual(row.valueLeft);
        expect.soft(row.wraps, 'a long label wraps').toBe('break-word');
    }
});

/**
 * A record's head in its slide-in, as v1.1's `html.embed` lays it out (RecordHead): the slide-in's header names the
 * record, so its chips start the head with no indent; its actions follow on rows that each fill the slide-in, so no
 * button is left alone at one side; its links stack as label and value rows.
 */
for (const [kind, list, id] of [
    ['segment', '/segments/library', () => seeded().segment],
    ['voucher', '/vouchers', () => seeded().voucher],
    ['tier', '/loyalty/analytics', () => 'GOLD'],
    ['campaign', '/campaigns', () => seeded().campaignSent],
    ['automation', '/automations', () => seeded().automation],
] as const) {
    test(`a ${kind}'s head in its slide-in starts flush, fills its action rows and stacks its links`, async ({ page }) => {
        await open(page, `${list}?preview=${kind}:${id()}`);
        await loaded(page);

        const inner = page.frames().find((one) => one.name() === 'cdp-record')!;
        const head = await inner.evaluate(() => {
            const box = (element: Element) => element.getBoundingClientRect();
            const root = document.querySelector('.record-head')!;
            const chips = [...root.querySelectorAll('h1 > *')].filter((chip) => box(chip).width > 1);
            const buttons = [...root.querySelectorAll('.page-head-acts > *')].map(box).filter((button) => button.width > 0);
            const rows = new Map<number, DOMRect[]>();
            buttons.forEach((button) => rows.set(Math.round(button.top), [...(rows.get(Math.round(button.top)) ?? []), button]));

            return {
                left: box(root).left,
                right: box(root).right,
                chip: chips.length ? box(chips[0]).left : null,
                rows: [...rows.values()].map((row) => ({ left: Math.min(...row.map((one) => one.left)), right: Math.max(...row.map((one) => one.right)), count: row.length })),
                links: [...document.querySelectorAll('.rec-links > *')].map((link) => ({ label: getComputedStyle(link, '::before').content, width: box(link).width })),
            };
        });

        expect(head.chip, 'the first chip, at the head\'s left').toBeCloseTo(head.left, 0);
        expect(head.rows.length, 'rows of actions').toBeGreaterThan(0);

        for (const row of head.rows) {
            expect.soft(row.left, 'an action row starts at the head\'s left').toBeCloseTo(head.left, 0);
            expect.soft(row.right, `an action row of ${row.count} fills the head`).toBeCloseTo(head.right, 0);
        }

        for (const link of head.links) {
            expect.soft(link.label, 'each link row has its label').toMatch(/^"[A-Z]/);
            expect.soft(link.width, 'each link row spans the head').toBeCloseTo(head.right - head.left, 0);
        }
    });
}

test("a Member in the Segment builder's preview opens over the rule, which keeps its unsaved edits", async ({ page }) => {
    await open(page, '/segments/create');
    await page.getByTestId('segment-name').fill('Not saved yet');

    const member = page.getByTestId('preview-sample').locator('tbody tr').first();
    await member.locator('td').nth(2).click();
    await loaded(page);
    await expect(frame(page).getByTestId('member-joined-link')).toBeVisible();

    await page.getByTestId('record-close').click();
    await expect(sheet(page)).toHaveCount(0);
    await expect(page).toHaveURL(/\/segments\/create$/);
    await expect(page.getByTestId('segment-name')).toHaveValue('Not saved yet');
});
