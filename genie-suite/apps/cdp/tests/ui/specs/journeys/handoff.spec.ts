import type { BrowserContext, Locator, Page } from '@playwright/test';
import { dmy, expect, malaysianToday, open, seeded, test } from '../../fixtures';

/**
 * A builder in a builder (CDP prototype v1.1 `builder-frame.js` `BFRAME.handoff`, W8): Build a segment and New Voucher
 * open their builder in a new tab, and say so first. Saved there, the new tab shows its done card in place of the
 * record's page and hands the record back; the builder's tab picks it, once, with a toast. Create Voucher makes it
 * live (ADR-041 §3), so the plan can send it at once; Save as Draft in the new tab stays in the builder.
 */

/** Clicks a link that opens a new tab, and waits for the tab's page. */
async function openTab(context: BrowserContext, link: Locator): Promise<Page> {
    const [tab] = await Promise.all([context.waitForEvent('page'), link.click()]);
    await tab.waitForLoadState('networkidle');

    return tab;
}

/** Fills in the Voucher builder as little as it takes, and creates the Voucher. */
async function createVoucher(tab: Page, name: string): Promise<void> {
    await tab.getByTestId('voucher-name').fill(name);
    await tab.getByTestId('amount').fill('4');
    await tab.getByTestId('continue').click();
    await tab.getByTestId('order-type-dine_in').click();
    await tab.getByTestId('continue').click();
    await tab.getByTestId('valid-from').fill(dmy(malaysianToday()));
    await tab.getByTestId('valid-until').fill('31/12/2099');
    await tab.getByTestId('continue').click();
    await tab.getByTestId('continue').click();
    await tab.getByTestId('distribution-catalogue').click();
    await tab.getByTestId('continue').click();
    await tab.getByTestId('save-voucher').click();
}

const toast = (page: Page, text: string): Locator => page.locator('[data-sonner-toast]').filter({ hasText: text });

test('Build a segment opens the Segment builder in a new tab; saved there, its done card, and the Campaign picks it with a toast', async ({ page, context }) => {
    await open(page, `/campaigns/build?goal=scratch&segment=${seeded().segment}`);
    await expect(page.getByTestId('step-meta')).toHaveText(/^Step 2 of \d+$/);

    // It says it opens a new tab, before staff go.
    const link = page.getByTestId('build-segment');
    await expect(link).toHaveAttribute('target', '_blank');
    await expect(link).toHaveAttribute('aria-label', 'Build a segment (opens in a new tab)');
    await link.hover();
    await expect(page.getByTestId('hover-tip')).toContainText('Opens the segment builder in a new tab. Your campaign stays open here.');

    const tab = await openTab(context, link);
    await expect(tab).toHaveURL(/\/segments\/create\?(?=.*\bfrom=campaign\b)(?=.*\bfield=seg\b)(?=.*\btab=T[a-z0-9]+\b)/);
    const name = `Hand-off Segment ${Date.now()}`;
    await tab.getByTestId('segment-name').fill(name);
    await tab.getByTestId('save-segment').click();

    // The new tab stays, with its done card, in place of moving on to the Segment.
    const done = tab.getByTestId('handoff-done');
    await expect(done).toContainText(`Segment ${name} Saved`);
    await expect(done).toContainText('It is picked in your campaign. You can close this tab.');
    await expect(tab).toHaveURL(/\/segments\/create\?.*from=campaign/);
    await expect(tab.getByTestId('handoff-view')).toHaveText('View Segment');
    await expect(tab.getByTestId('handoff-view')).toHaveAttribute('href', /\/segments\/\d+$/);
    await expect(tab.getByTestId('handoff-draft')).toHaveCount(0);

    // At 390 the card fits the screen, and its title names the Segment in full, wrapping.
    await tab.setViewportSize({ width: 390, height: 844 });
    expect(await tab.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
    expect(await done.locator('h2').evaluate((title) => title.scrollWidth <= title.clientWidth)).toBe(true);

    await Promise.all([tab.waitForEvent('close'), tab.getByTestId('handoff-close').click()]);

    // Back in the Campaign: picked, once, with its toast, and the plan not saved yet.
    await page.bringToFront();
    await expect(page.getByTestId('segment')).toContainText(name);
    await expect(toast(page, `Segment ${name} picked`)).toBeVisible();
    await expect(page.getByTestId('save-state')).toHaveText('Not saved yet');
});

test('New Voucher from a Campaign: saved as a draft and then created in a new tab, picked on return, ready to send', async ({ page, context }) => {
    await open(page, `/campaigns/build?goal=scratch&segment=${seeded().segment}`);
    await page.getByTestId('step-3').click();

    const link = page.getByTestId('new-voucher');
    await expect(link).toHaveAttribute('aria-label', 'New Voucher (opens in a new tab)');
    await link.hover();
    await expect(page.getByTestId('hover-tip')).toContainText('Opens the voucher builder in a new tab. Your campaign stays open here.');

    const tab = await openTab(context, link);
    await expect(tab).toHaveURL(/\/vouchers\/create\?(?=.*\bfrom=campaign\b)(?=.*\bfield=voucher\b)(?=.*\btab=T[a-z0-9]+\b)/);
    const name = `Hand-off RM4 off ${Date.now()}`;

    // Save as Draft first: the tab stays in the builder, still the Campaign's, and nothing is handed back yet.
    await tab.getByTestId('voucher-name').fill(name);
    await tab.getByTestId('save-draft').click();
    await expect(tab).toHaveURL(/\/vouchers\/\d+\/edit\?(?=.*\bfrom=campaign\b)(?=.*\bfield=voucher\b)/);
    await expect(tab.getByTestId('save-state')).toHaveText('Draft saved');
    await createVoucher(tab, name);

    const done = tab.getByTestId('handoff-done');
    await expect(done).toContainText(`Voucher ${name} Created`);
    await expect(done).toContainText('It is picked in your campaign. You can close this tab.');
    await expect(tab.getByTestId('handoff-draft')).toHaveCount(0);
    await expect(tab.getByTestId('handoff-view')).toHaveText('View Voucher');

    await page.bringToFront();
    await expect(page.getByTestId('voucher')).toContainText(name);
    await expect(toast(page, `Voucher ${name} picked`)).toBeVisible();

    // Created, so Review asks nothing of it.
    await page.getByTestId(/^step-\d+$/).last().click();
    await expect(page.getByTestId('review')).toBeVisible();
    await expect(page.getByText('That Voucher is still a draft.')).toHaveCount(0);

    // View Voucher opens it, Ready.
    await tab.getByTestId('handoff-view').click();
    await expect(tab).toHaveURL(/\/vouchers\/\d+$/);
    await expect(tab.getByTestId('voucher-stage')).toHaveText('Ready');
    await tab.close();
});

test('New Voucher from an Automation hands the Voucher back to the Automation, which picks it', async ({ page, context }) => {
    await open(page, '/automations/build?trigger=points_expiring');
    await page.getByTestId('step-3').click();

    const link = page.getByTestId('new-voucher');
    await link.hover();
    await expect(page.getByTestId('hover-tip')).toContainText('Opens the voucher builder in a new tab. Your automation stays open here.');

    const tab = await openTab(context, link);
    await expect(tab).toHaveURL(/\/vouchers\/create\?(?=.*\bfrom=automation\b)(?=.*\bfield=voucher\b)(?=.*\btab=T[a-z0-9]+\b)/);
    const name = `Hand-off points RM4 off ${Date.now()}`;
    await createVoucher(tab, name);

    await expect(tab.getByTestId('handoff-done')).toContainText('It is picked in your automation. You can close this tab.');
    await expect(tab.getByTestId('handoff-draft')).toHaveCount(0);
    await Promise.all([tab.waitForEvent('close'), tab.getByTestId('handoff-close').click()]);

    await page.bringToFront();
    await expect(page.getByTestId('voucher')).toContainText(name);
    await expect(toast(page, `Voucher ${name} picked`)).toBeVisible();
});

test('a hand-off message not as the app writes it is dropped: nothing picked, no toast, no page error', async ({ page }) => {
    await open(page, `/campaigns/build?goal=scratch&segment=${seeded().segment}`);
    await expect(page.getByTestId('build-segment')).toBeVisible();
    const tab = await page.evaluate(() => sessionStorage.getItem('cdp.handoff.tab'));
    expect(tab).toBeTruthy();

    for (const data of [undefined, null, { kind: 'foo', id: 1, name: 'Odd' }, { kind: 'segment', id: 'abc', name: 5 }, { kind: 'segment', id: -1, name: 'Below zero' }]) {
        await page.evaluate(
            ([to, made]) => {
                localStorage.setItem('cdp.handoff', JSON.stringify({ data: made, to, at: Date.now() }));
                window.dispatchEvent(new Event('focus'));
            },
            [tab, data] as const,
        );
        await expect.poll(() => page.evaluate(() => localStorage.getItem('cdp.handoff'))).toBeNull();
    }

    await expect(page.locator('[data-sonner-toast]').filter({ hasText: 'picked' })).toHaveCount(0);
});
