import type { Page } from '@playwright/test';
import { dmy, expect, malaysianToday, open, test } from '../fixtures';

const heads = (page: Page) => page.locator('[data-test="list-table"] thead th');

const stored = (page: Page, key: string): Promise<unknown> => page.evaluate((one) => JSON.parse(window.localStorage.getItem(one) ?? 'null'), key);

/** Sets a list's stored choice, as an earlier visit left it, and opens the list again. */
async function storeAndOpen(page: Page, key: string, keys: string[], path: string): Promise<void> {
    await page.evaluate(([one, value]) => window.localStorage.setItem(one, value), [key, JSON.stringify(keys)] as const);
    await open(page, path);
}

/**
 * A list keeps the columns Edit Columns leaves it with, per browser, under the key it has always used, so a choice
 * staff made before still reads (`useShownColumns`). Edit Columns is the same at either width, so a desktop is enough.
 */
test.describe('Edit Columns', () => {
    test.skip(({ isMobile }) => isMobile, 'Edit Columns keeps its choice the same way at every width');

    for (const [list, path, key] of [
        ['All Members', '/members', 'cdp.members.columns.hifi'],
        ['All Orders', '/transactions', 'cdp.transactions.columns.hifi'],
        ['All Segments', '/segments/library', 'cdp.segments.columns'],
        ['All Vouchers', '/vouchers', 'cdp.vouchers.columns'],
        ['Points-to-voucher', '/rewards', 'cdp.rewards.columns'],
        ['All Referrals', '/referrals/all', 'cdp.referrals.columns'],
        ['All Campaigns', '/campaigns', 'cdp.campaigns.columns'],
        ['All Automations', '/automations', 'cdp.automations.columns'],
        ['WhatsApp Templates', '/messaging/templates', 'cdp.templates.columns'],
    ] as const) {
        test(`${list} keeps the columns Edit Columns leaves it with, under its own key`, async ({ page }) => {
            await open(page, path);
            const before = await heads(page).count();

            await page.getByTestId('edit-columns').click();
            // A column the list shows, to take away.
            const pick = page.locator('.cols-list [data-test^="column-pick-"][aria-checked="true"]').first();
            const column = (await pick.getAttribute('data-test'))!.replace('column-pick-', '');
            await pick.click();
            await page.getByTestId('columns-save').click();
            await expect(heads(page)).toHaveCount(before - 1);

            const kept = await stored(page, key);
            expect(Array.isArray(kept) && !kept.includes(column)).toBe(true);

            await page.reload();
            await page.waitForLoadState('networkidle');
            await expect(heads(page)).toHaveCount(before - 1);
        });
    }

    test("All Segments reads a choice stored with Kind as Family, Kind's successor", async ({ page }) => {
        await open(page, '/segments/library');
        await storeAndOpen(page, 'cdp.segments.columns', ['kind'], '/segments/library');

        await expect(heads(page)).toHaveCount(2);
        await expect(heads(page).nth(1)).toContainText('Family');
    });

    test("a Campaign Performance view shows its own columns and leaves All Campaigns' stored choice as it was", async ({ page }) => {
        await open(page, '/campaigns');
        await storeAndOpen(page, 'cdp.campaigns.columns', ['status'], '/campaigns?view=roi');

        // The name, then the view's seven.
        await expect(heads(page)).toHaveCount(8);
        expect(await stored(page, 'cdp.campaigns.columns')).toEqual(['status']);

        await open(page, '/campaigns');
        await expect(heads(page)).toHaveCount(2);
    });

    /** A figure's header says what it counts, on hover (v1.1 `th[data-tip]`): one column on each list whose prototype has tips. */
    for (const [list, path, label, tip] of [
        ['All Members', '/members', 'Orders', 'Orders this member has placed, all time.'],
        ['All Segments', '/segments/library', 'Average Order', 'Average member order value, before vouchers.'],
        ['All Campaigns', '/campaigns', 'Opt-outs', 'Members who opted out within 14 days of a message.'],
        ['All Automations', '/automations', 'Sent This Month', 'Messages that went out this month, on any channel.'],
        ['Points-to-voucher', '/rewards', 'Redemptions', 'Times members claimed it with points, in the chosen dates.'],
        ['All Vouchers', '/vouchers', 'Use Rate', 'Used as a share of those issued.'],
    ] as const) {
        test(`${list}'s ${label} says what it counts from its header`, async ({ page }) => {
            await open(page, path);
            const head = heads(page).filter({ hasText: label }).first();

            if (!(await head.isVisible())) {
                await page.getByTestId('edit-columns').click();
                await page.locator('.cols-list [data-test^="column-pick-"]', { hasText: label }).first().click();
                await page.getByTestId('columns-save').click();
            }

            await head.locator('.data-tbl-tip').hover();
            await expect(page.getByTestId('hover-tip')).toContainText(tip);
        });
    }

    /**
     * All Vouchers in Voucher Performance's views (v1.1 `vouchers.html` `VVIEWS`, PV-38): the address names the view, its
     * columns show this once, sorted by its figure, and clearing it gives back the plain list. `?sort=` sorts by a column,
     * shown for the visit.
     */
    test("All Vouchers opens in a named view or sorted by a column, and clearing it leaves the stored choice as it was", async ({ page }) => {
        await open(page, '/vouchers');
        await storeAndOpen(page, 'cdp.vouchers.columns', ['status'], '/vouchers?view=acquisition');

        await expect(page.getByTestId('list-view')).toContainText('View: Acquisition and Retention');
        // The name, then the view's eight.
        await expect(heads(page)).toHaveCount(9);
        await expect(heads(page).filter({ hasText: 'New Members' })).toHaveAttribute('aria-sort', 'descending');
        expect(await stored(page, 'cdp.vouchers.columns')).toEqual(['status']);

        await page.getByTestId('clear-view').click();
        await expect(page.getByTestId('list-view')).toHaveCount(0);
        await expect(page).toHaveURL(/\/vouchers$/);
        await expect(heads(page)).toHaveCount(2);

        await open(page, '/vouchers?sort=spent');
        await expect(page.getByTestId('list-view')).toContainText('View: Sorted by Points Spent');
        await expect(heads(page)).toHaveCount(3);
        await expect(heads(page).nth(2)).toContainText('Points Spent');
    });

    test("All Vouchers reads a choice stored with Value Given and Valid Until as Discount Given and Issuing To, v1.1's", async ({ page }) => {
        await open(page, '/vouchers');
        await storeAndOpen(page, 'cdp.vouchers.columns', ['valueGiven', 'until'], '/vouchers');

        await expect(heads(page)).toHaveCount(3);
        await expect(heads(page).nth(1)).toContainText('Issuing To');
        await expect(heads(page).nth(2)).toContainText('Discount Given');
    });

    test("All Members' views say who each holds, on hover", async ({ page }) => {
        await open(page, '/members');
        await page.getByTestId('member-tabs').getByRole('tab', { name: /^Closed/ }).hover();

        await expect(page.getByTestId('hover-tip')).toContainText('Accounts no longer open, left out of All: personal data removed on request.');
    });

    test("All Orders' Edit Columns names the order type Service and the amount before charges Subtotal, as v1.1", async ({ page }) => {
        await open(page, '/transactions');
        await page.getByTestId('edit-columns').click();

        await expect(page.getByTestId('column-pick-orderType')).toContainText('Service');
        await expect(page.getByTestId('column-pick-gross')).toContainText('Subtotal');
        await expect(page.locator('.cols-list')).not.toContainText('Order Type');
        await expect(page.locator('.cols-list')).not.toContainText('Gross');
    });
});


/**
 * A column menu opens beside its header and takes its filter, at either width, on a column with a header tip too: the
 * tip's tooltip used to take the menu's anchor, so the menu stayed unplaced above the page (W17). All Members' Joined
 * (a date filter) and Marketing (a tick filter), both with tips, shown through Edit Columns. State's menu, with its
 * search over 17 states, is taller than the room on either side of its header on a phone: it moves into the window, as
 * v1.1's menus do (`shell.js` `fitBox`), with its search, sort and footer in view.
 */
test("All Members' Joined, Marketing and State menus, shown through Edit Columns, open on screen and filter", async ({ page }) => {
    await open(page, '/members');
    await page.getByTestId('edit-columns').click();

    for (const key of ['joined', 'consent', 'state']) {
        const pick = page.getByTestId(`column-pick-${key}`);

        if ((await pick.getAttribute('aria-checked')) !== 'true') {
            await pick.click();
        }
    }

    await page.getByTestId('columns-save').click();

    // Joined: From and To, then Apply.
    const today = malaysianToday();
    const from = `${today.slice(0, 4)}-01-01`;
    await page.getByTestId('column-joined').click();
    const joined = page.getByTestId('column-menu-joined');
    await expect(joined).toBeInViewport({ ratio: 1 });
    await joined.getByTestId('filter-from').fill(dmy(from));
    await joined.getByTestId('filter-to').fill(dmy(today));
    await joined.getByTestId('filter-apply').click();
    await expect(joined).toHaveCount(0);
    await expect(page).toHaveURL((url) => url.searchParams.get('filter[joined]') === `${from}..${today}`);
    await expect(page.getByTestId('column-joined')).toHaveClass(/is-filtered/);

    // Marketing: a tick applies at once.
    await page.getByTestId('column-consent').click();
    const marketing = page.getByTestId('column-menu-consent');
    await expect(marketing).toBeInViewport({ ratio: 1 });
    await marketing.getByRole('checkbox', { name: 'Do Not Direct Market' }).click();
    await expect(page).toHaveURL((url) => url.searchParams.get('filter[consent]') === 'dnd');
    await expect(page.getByTestId('column-consent')).toHaveClass(/is-filtered/);
    await page.keyboard.press('Escape');

    // State: search, sort and footer in view; a tick applies at once.
    await page.getByTestId('column-state').click();
    const state = page.getByTestId('column-menu-state');
    await expect(state).toBeInViewport({ ratio: 1 });
    await expect(state.getByRole('searchbox')).toBeInViewport({ ratio: 1 });
    await expect(state.getByTestId('sort-asc')).toBeInViewport({ ratio: 1 });
    await expect(state.locator('.col-filter-foot')).toBeInViewport({ ratio: 1 });
    await state.getByRole('checkbox', { name: 'Selangor' }).click();
    await expect(page).toHaveURL((url) => url.searchParams.get('filter[state]') === 'selangor');
    await expect(page.getByTestId('column-state')).toHaveClass(/is-filtered/);
});

/**
 * WhatsApp Templates' Template column takes the rest of the width, 220px at least, as v1.1's does
 * (`whatsapp-templates.html` `onDraw`), so on a phone the Status header is beside it, not under it (W18): its menu
 * opens with a normal click and lies in view. At a desktop the Template column fills what the others leave.
 */
test("WhatsApp Templates' Template column takes the rest, and the Status menu opens from its header", async ({ page, isMobile }) => {
    await open(page, '/messaging/templates');

    const table = page.getByTestId('list-table');
    const template = (await heads(page).first().boundingBox())!;
    const wrap = (await table.locator('xpath=..').boundingBox())!;

    if (isMobile) {
        expect(template.width).toBeLessThanOrEqual(230);
        expect(template.width).toBeGreaterThanOrEqual(215);

        await page.getByTestId('column-status').click();
        await expect(page.getByTestId('column-menu-status')).toBeInViewport({ ratio: 1 });
        await page.keyboard.press('Escape');
    } else {
        const others = 120 + 120 + 140 + 150 + 120 + 240;
        expect(template.width).toBeGreaterThan(220);
        expect(Math.abs(template.width + others - wrap.width)).toBeLessThan(4);
    }
});
