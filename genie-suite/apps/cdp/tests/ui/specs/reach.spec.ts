import type { Page } from '@playwright/test';

import { expect, open, seeded, test } from '../fixtures';

/**
 * Who a Campaign can reach (CDP prototype v1.1 `members.html` `reachPanel()`, `reachable-members.html`; gaps W6), at
 * both sizes: the Reachable tab's link opens the drawer, its rows by channel combination adding up to the Reachable
 * total, Who you can't reach filtering the list, its broadcast channels SMS, WhatsApp and push; the drawer leads to the
 * Reachable Members page, whose breakdown is the broadcast channels, each a share of the reachable. And the Member data
 * W6 adds: Preferred Payment on the profile, and All Members' new columns in Edit Columns.
 */
const drawer = (page: Page) => page.getByTestId('reach-drawer');

test('the Reachable tab opens who can get each broadcast channel, and why the others cannot be reached', async ({ page }) => {
    await open(page, '/members');
    await expect(page.getByTestId('reach-open')).toHaveCount(0);

    await page.getByTestId('tab-reachable').click();
    await page.getByTestId('reach-open').click();
    await expect(drawer(page)).toBeVisible();
    await expect(drawer(page).getByTestId('reach-total')).toBeVisible();

    // The combinations add up to the Reachable total, which is the tab's count.
    const count = (text: string | null): number => Number((text ?? '').replace(/\D/g, ''));
    const parts = await drawer(page).locator('.rch-row[data-combo]').locator('.rch-n').allTextContents();
    const total = count(await drawer(page).getByTestId('reach-total').locator('.rch-n').textContent());
    expect(parts.length).toBeGreaterThan(0);
    expect(parts.reduce((sum, part) => sum + count(part), 0)).toBe(total);
    expect(total).toBe(count(await page.getByTestId('tab-reachable').locator('.list-tabs-n').textContent()));

    // Every combination of SMS, WhatsApp and push the seed has, each once; and each broadcast channel's performance.
    const combos = ['sms+whatsapp+push', 'sms+whatsapp', 'sms+push', 'sms', 'whatsapp+push', 'whatsapp', 'push'];

    for (const combo of combos) {
        await expect(drawer(page).locator(`.rch-row[data-combo="${combo}"]`)).toHaveCount(1);
    }

    await expect(drawer(page).locator('.rch-row[data-combo="sms+whatsapp+push"]')).toContainText('SMS + WhatsApp + Push Notification');
    await expect(drawer(page).locator('.rch-row[data-combo="whatsapp"]')).toContainText('WhatsApp only');

    for (const channel of ['sms', 'whatsapp', 'push']) {
        await expect(drawer(page).getByTestId(`reach-channel-${channel}`)).toBeVisible();
    }

    await expect(drawer(page).getByTestId('reach-dnd')).toContainText(/[1-9]/);

    // The drawer fits the window, with a strip of the page left on a phone.
    const box = (await drawer(page).boundingBox())!;
    const width = page.viewportSize()!.width;
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(width);

    await drawer(page).getByTestId('reach-show-dnd').click();
    await expect(drawer(page)).toHaveCount(0);
    await expect(page).toHaveURL(/filter%5Bconsent%5D=dnd|filter\[consent\]=dnd/);
    await expect(page.locator('[data-consent="do_not_market"]').first()).toBeVisible();
    await expect(page.locator('[data-consent="consented"]')).toHaveCount(0);

    await page.getByTestId('tab-reachable').click();
    await page.getByTestId('reach-open').click();
    await drawer(page).getByTestId('reach-show-none').click();
    await expect(page.locator('[data-consent="none"]').first()).toBeVisible();
    await expect(page.locator('[data-consent="do_not_market"]')).toHaveCount(0);

    await page.getByTestId('tab-all').click();
    await page.getByTestId('tab-reachable').click();
    await page.getByTestId('reach-open').click();
    await drawer(page).getByTestId('reach-show-reachable').click();
    await expect(page.getByTestId('tab-reachable')).toHaveAttribute('aria-selected', 'true');
});

test('the drawer leads to Reachable Members: the trend beside Total Members, and the broadcast channels as shares of the reachable', async ({ page }) => {
    await open(page, '/members?filter%5Bconsent%5D=sms%2Cwhatsapp%2Cpush');
    await page.getByTestId('reach-open').click();
    await drawer(page).getByTestId('reach-trend').click();

    await expect(page).toHaveURL(/\/members\/reachable$/);
    const breakdown = page.getByTestId('measure-breakdown');
    await expect(breakdown).toContainText('Reachable Members Breakdown');
    await expect(breakdown.locator('thead')).toContainText('Broadcast Channel');
    await expect(breakdown.locator('thead')).toContainText('Share of Reachable');
    await expect(breakdown.locator('tbody tr')).toHaveCount(3);

    for (const channel of ['SMS', 'WhatsApp', 'Push Notification']) {
        await expect(breakdown.locator('tbody')).toContainText(channel);
    }

    await expect(page.getByRole('checkbox', { name: 'Total Members' })).toBeVisible();
});

test('a Member\'s Preferred Payment is on their profile, and All Members offers the new columns', async ({ page, isMobile }) => {
    await open(page, `/members/${seeded().member}`);
    const preferences = page.getByTestId('profile-preferences');
    await preferences.locator('summary').click();
    const payment = preferences.locator('div', { has: page.getByText('Preferred Payment', { exact: true }) });
    await expect(payment.locator('dd')).toHaveText(/^(Cash|E-wallet|Card|Cash voucher|DuitNow|Loyalty points|Other)$/);

    test.skip(isMobile, 'Edit Columns lists the same columns at every width');
    await open(page, '/members');
    await expect(page.locator('[data-test="list-table"] thead')).toContainText('Referrals');
    await page.getByRole('button', { name: 'Edit Columns' }).click();

    for (const key of ['mainDayPart', 'mainPayment', 'addresses', 'referrals', 'referredBy']) {
        await expect(page.getByTestId(`column-pick-${key}`)).toBeVisible();
    }
});
