import type { Page } from '@playwright/test';
import { expect, open, seeded, test } from '../fixtures';

/**
 * The Member and Order pages (CDP prototype v1.1 `member.html`, `transaction.html`), at both sizes: the white record
 * header with its links row, the tabs above a Member's figures, and the tables paged on the server (a Member's Orders,
 * an order's Other Orders), which sort every order from a header, back to page one, the sort kept in the URL.
 */
const desktop = (): boolean => test.info().project.name !== 'phone';

/** The figures in a table column, read as numbers ("RM 1,234.50" is 1234.5). */
async function figures(page: Page, table: string, column: number): Promise<number[]> {
    const cells = await page.locator(`${table} tbody tr td:nth-child(${column})`).allTextContents();

    return cells.map((text) => Number(text.replace(/[^\d.-]/g, '')));
}

test("a Member's header: their initials, the stage with its rule, the actions, the links row, and the tabs above the figures", async ({ page }) => {
    await open(page, `/members/${seeded().member}`);

    await expect(page.locator('.record-head .id-tile--initials')).toHaveText(/^[A-Z]{1,2}$/);
    await expect(page.getByTestId('member-heading')).toHaveText(/^\+60/);
    await expect(page.getByTestId('member-more')).toHaveAttribute('aria-label', 'More actions');
    expect((await page.getByTestId('member-more').boundingBox())!.width).toBe(32);

    const links = page.getByTestId('record-links');
    await expect(links.getByTestId('member-tier-link')).toHaveAttribute('href', /^\/loyalty\/tiers\/[A-Z]/);
    await expect(links.getByTestId('member-tier-link')).toHaveAttribute('title', /^Open tier \(Earns ×/);
    await expect(links.getByTestId('member-joined-link')).toHaveText(/^Joined \d{1,2} [A-Z][a-z]{2}( \d{4})?$/);
    await expect(page.getByTestId('member-summary')).toHaveCount(0);

    // The tabs sit straight under the header, the four figures under them (v1.1 `.ent-top`): a white band edge to edge
    // with a bottom border, the tabs its last row.
    const tabs = (await page.locator('.seg-tabs').first().boundingBox())!;
    const kpis = (await page.getByTestId('kpis').boundingBox())!;
    expect(tabs.y).toBeLessThan(kpis.y);
    const band = page.getByTestId('record-band');
    await expect(band.locator('> .seg-tabs')).toHaveCount(1);
    expect(await band.evaluate((element) => [getComputedStyle(element).backgroundColor, getComputedStyle(element).borderBottomStyle])).toEqual(['rgb(255, 255, 255)', 'solid']);
    const bandBox = (await band.boundingBox())!;
    expect(bandBox.y + bandBox.height).toBeLessThanOrEqual(kpis.y);
    await expect(page.getByTestId('kpi-sales')).toContainText('Sales');
    await expect(page.getByTestId('profile')).toContainText(/Contact, consent, habits and sign-up, as at \d{1,2} [A-Z][a-z]{2}/);

    // Engagement keeps what the header and the figures do not show (28 Nov audit).
    for (const label of ['Status', 'Tier', 'Points Held']) {
        await expect(page.getByTestId('profile-engagement').locator('dt', { hasText: new RegExp(`^${label}$`) })).toHaveCount(0);
    }

    if (desktop()) {
        await page.getByTestId('member-stage').hover();
        await expect(page.getByTestId('hover-tip')).toContainText(/(Usually orders every|Too few orders for a rhythm of their own)/);
    }
});

test("a Member's Orders sort every order from a header, back to page one, the sort in the URL", async ({ page }) => {
    await open(page, `/members/${seeded().member}?tab=orders&orders=2`);
    const card = page.getByTestId('orders');
    await expect(card).toContainText('newest first');

    await card.getByTestId('sort-net').click();
    await expect(page).toHaveURL(/orders_sort=-net/);
    await expect(page).toHaveURL(/[?&]orders=1(&|$)/);
    await expect(card).toContainText('by Amount, high to low');

    const amounts = await figures(page, '[data-test="orders"] [data-test="list-table"]', 5);
    expect(amounts.length).toBeGreaterThan(1);
    expect([...amounts].sort((a, b) => b - a)).toEqual(amounts);

    // Again, low to high; a reload keeps it.
    await card.getByTestId('sort-net').click();
    await expect(page).toHaveURL(/orders_sort=net/);
    await page.reload();
    await expect(page.getByTestId('orders')).toContainText('by Amount, low to high');
});

test('a referrer\'s links row counts their successful referrals and opens the Referrals tab, friends Status second', async ({ page }) => {
    await open(page, `/members/${seeded().referrer}`);
    await page.getByTestId('member-referrals-link').click();
    await expect(page).toHaveURL(/tab=referrals/);

    await expect(page.getByTestId('friends').locator('thead th')).toHaveText(['Friend', 'Status', 'Joined', /First Order/]);
});

test('a Member who referred no one has one Referrals card saying why', async ({ page }) => {
    await open(page, `/members/${seeded().unreferred}?tab=referrals`);
    const card = page.getByTestId('referred-friends');

    await expect(card).toContainText('Referrals');
    await expect(card).not.toContainText('Friends They Referred');
    await expect(card.getByTestId('no-referrals')).toHaveText(/^(No referrals yet\. Invites are sent from Refer a Friend in the Mobile App\.|This member has no app account, so they can't invite friends yet\.)$/);
    await expect(page.getByTestId('member-referrals-link')).toHaveCount(0);
});

test("an order's header: the receipt tile, its status, and links to its outlet, channel and Member", async ({ page }) => {
    await open(page, `/transactions/${seeded().order}`);

    await expect(page.locator('.record-head .id-tile--grey svg')).toHaveCount(1);
    await expect(page.getByTestId('order-status')).toBeVisible();
    await expect(page.getByTestId('order-outlet-link')).toHaveAttribute('href', /^\/transactions\?filter%5Boutlet%5D=/);
    await expect(page.getByTestId('order-channel-link')).toHaveAttribute('href', /^\/transactions\?filter%5Bchannel%5D=/);
    await expect(page.getByTestId('order-date-link')).toHaveAttribute('title', /^Day Part: /);
    // The heading line names the Member to staff who may see personal data (v1.1); the title keeps their Member ID.
    await expect(page.getByTestId('member-link')).not.toHaveText(/^CUS-\d+$/);
    await expect(page.getByTestId('member-link')).toHaveAttribute('title', /^Open member: CUS-\d+$/);

    // Outlet and channel are in the header, so Order Details leaves them out; Service Type is the registry's word.
    for (const label of ['Outlet', 'Order Channel', 'Order Type']) {
        await expect(page.getByTestId('details').locator('dt', { hasText: new RegExp(`^${label}$`) })).toHaveCount(0);
    }

    await expect(page.getByTestId('details')).toContainText('Service Type');
    await expect(page.getByTestId('member')).toContainText('Sales');

    // Items end on their Subtotal; the breakdown reads as v1.1, Subtotal, charges, discounts, Grand Total; the Points card
    // from the Grand Total, the tier's earn rate, Points Earned to when they expire.
    await expect(page.getByTestId('lines-subtotal')).toContainText('Subtotal');
    const breakdown = await page.getByTestId('breakdown').locator('dt').allTextContents();
    const order = ['Subtotal', 'Service Charge', 'SST', 'Promotion Discount', 'Voucher Discount', 'Grand Total'].filter((label) => breakdown.some((text) => text.trim() === label));
    expect(breakdown.map((text) => text.trim()).filter((text) => order.includes(text))).toEqual(order);
    expect(order.slice(0, 1)).toEqual(['Subtotal']);
    const points = page.getByTestId('points');
    await expect(points.locator('dt').first()).toHaveText('Grand Total');
    await expect(page.getByTestId('points-earn-rate')).toContainText(/Earn Rate/);
    await expect(page.getByTestId('points-earn-rate').locator('dd')).toHaveText(/^×[\d.]+$/);
    await expect(page.getByTestId('points-expiry').locator('dt')).toHaveText(/^Points Expired?$/);

    await page.getByTestId('order-outlet-link').click();
    await expect(page).toHaveURL(/\/transactions\?filter%5Boutlet%5D=/);
    await expect(page.getByTestId('orders-card')).toBeVisible();
});

test("a Guest's order links to All Orders' Guest tab", async ({ page }) => {
    await open(page, `/transactions/${seeded().guestOrder}`);

    await expect(page.getByTestId('order-guest-link')).toHaveText('Guest order');
    await expect(page.getByTestId('order-guest-link')).toHaveAttribute('href', '/transactions?filter%5Bmember%5D=walk_in');
    await expect(page.getByTestId('member-link')).toHaveCount(0);
    // No Points card for a Guest (v1.1).
    await expect(page.getByTestId('points')).toHaveCount(0);
    await expect(page.getByTestId('breakdown')).toBeVisible();
});

test("an order's Other Orders sort every order from a header, and a row opens in the slide-in", async ({ page }) => {
    await open(page, `/transactions/${seeded().order}`);
    const others = page.getByTestId('others');
    await expect(others.locator('thead th')).toHaveText([/Order No/, /Date/, /Outlet/, /Order Channel/, /Service Type/, /Grand Total/, /Points Earned/]);

    await others.getByTestId('sort-total').click();
    await expect(page).toHaveURL(/others_sort=-total/);
    await expect(page).toHaveURL(/[?&]others=1(&|$)/);
    const totals = await figures(page, '[data-test="others"]', 6);
    expect([...totals].sort((a, b) => b - a)).toEqual(totals);

    // The row, not its link, opens the order in the slide-in.
    await others.locator('tbody tr').first().locator('td').nth(1).click();
    await expect(page).toHaveURL(/[?&]preview=order%3A\d+/);
    await expect(page.getByTestId('record-slide-in')).toBeVisible();
    await expect(page.getByTestId('record-slide-in').locator('.rec-loading')).toHaveCount(0, { timeout: 15_000 });
});

test("in the slide-in an order's tables keep their main columns", async ({ page }) => {
    await open(page, `/transactions?preview=order:${seeded().order}`);
    const frame = page.frameLocator('[data-test="record-frame"]');
    await expect(page.getByTestId('record-slide-in').locator('.rec-loading')).toHaveCount(0, { timeout: 15_000 });

    await expect(frame.getByTestId('others').locator('thead th:visible')).toHaveText([/Order No/, /Date/, /Grand Total/]);
});

test('All Orders offers Customer and Payment, off until picked: Member or Guest as chips, and how each order was paid', async ({ page }) => {
    await open(page, '/transactions');
    await page.evaluate(() => window.localStorage.setItem('cdp.transactions.columns.hifi', JSON.stringify(['date', 'customer', 'payment', 'total'])));
    await open(page, '/transactions?filter[member]=walk_in');

    const table = page.getByTestId('list-table');
    const heads = (await table.locator('thead th').allTextContents()).map((text) => text.trim());
    const customer = heads.findIndex((text) => text.startsWith('Customer'));
    expect(customer).toBeGreaterThan(0);
    expect(heads.findIndex((text) => text.startsWith('Payment'))).toBeGreaterThan(0);
    await expect(table.locator('tbody tr').first().locator('td').nth(customer).locator('.tchip')).toHaveText('Guest');
});

test('New Import reads as v1.1: Import Type, File and Template Columns', async ({ page }) => {
    await open(page, '/members/imports/create');

    await expect(page.getByTestId('import-card')).toContainText('Import Type');
    await expect(page.getByTestId('import-card')).not.toContainText('What are you importing?');
    await expect(page.getByTestId('import-template')).toContainText('Template Columns');
    await expect(page.getByTestId('summary')).toContainText('Rows that fail are held back in an error file.');
});
