import { expect, open, seeded, test } from '../../fixtures';

/**
 * Referral journeys (D5): staff change the rules and read them back; a referral in All Referrals opens its referrer's
 * Referrals tab with the friend marked; a figure on Referral Performance opens its page over the same dates. They run after every read-only spec (the journeys project).
 */
test('staff change the yearly cap in its dialog, Referral Rules reads it back, and Undo puts it back', async ({ page }) => {
    await open(page, '/referrals/rules');
    await expect(page.getByTestId('referrals-enabled')).toBeChecked();
    const cap = (await page.getByTestId('yearly-cap').textContent())!;

    await page.getByTestId('edit-limits').click();
    await expect(page.getByTestId('limits-form')).toBeVisible();
    await page.getByTestId('yearly-cap-input').fill('12');
    await page.getByTestId('save-rules').click();

    await expect(page.getByTestId('limits-form')).toHaveCount(0);
    await expect(page).toHaveURL(/\/referrals\/rules$/);
    await expect(page.getByTestId('yearly-cap')).toContainText('Up to 12 successful referrals');
    const toast = page.locator('[data-sonner-toast]').first();
    await expect(toast).toContainText('Referral rules saved; they apply to friends who join from now');

    await toast.getByRole('button', { name: 'Undo' }).click();
    await expect(page.getByTestId('yearly-cap')).toHaveText(cap);
});

test('the old form\'s link lands on Referral Rules', async ({ page }) => {
    await open(page, '/referrals/rules/edit');
    await expect(page).toHaveURL(/\/referrals\/rules$/);
    await expect(page.getByTestId('referral-programme')).toBeVisible();
});

test('a referral in All Referrals opens its referrer\'s Referrals tab with the friend marked', async ({ page }) => {
    const { referrer } = seeded();

    await open(page, '/referrals/all');
    await expect(page.getByTestId('referrals-card')).toBeVisible();
    const link = page.locator(`[data-test^="referrer-"][href^="/members/${referrer}?"]`).first();
    const href = (await link.getAttribute('href'))!;
    const friend = new URL(href, 'http://cdp').searchParams.get('friend');

    await open(page, href);
    await expect(page.getByTestId('referred-friends')).toBeVisible();
    await expect(page.getByTestId(`friend-${friend}`)).toHaveClass(/is-selected/);
    await expect(page.getByTestId('member-referral-code')).not.toBeEmpty();
});

test('a Referral Performance card opens its trend page over the same dates, and Invites Sent opens from the funnel', async ({ page }) => {
    await open(page, '/referrals?period=91');
    await page.getByTestId('kpi-successful').click();
    await expect(page).toHaveURL(/\/referrals\/performance\/successful-referrals\?period=91$/);
    await expect(page.getByTestId('measure-trend')).toBeVisible();
    await expect(page.getByTestId('measure-breakdown')).toBeVisible();

    await open(page, '/referrals?period=91');
    await page.getByTestId('funnel-link-1').click();
    await expect(page).toHaveURL(/\/referrals\/performance\/invites-sent\?period=91$/);
    await expect(page.getByTestId('measure-trend')).toBeVisible();
});
