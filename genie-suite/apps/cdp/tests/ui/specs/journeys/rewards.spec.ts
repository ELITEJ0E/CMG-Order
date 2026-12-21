import { dmy, expect, open, test } from '../../fixtures';

/**
 * Points-to-voucher journeys: staff offer a Voucher for points to some Tiers, and the list shows it. They run after
 * every read-only spec (the journeys project); the next run starts from fresh data.
 */
test('staff offer a Voucher for points to one Tier, and Points-to-voucher lists it Running', async ({ page }) => {
    await open(page, '/rewards/create');
    await expect(page.getByTestId('save-state')).toHaveText('Not saved yet');

    await page.getByTestId('reward-voucher-select').click();
    await page.locator('[data-test^="reward-voucher-select-"]').first().click();
    await expect(page.getByTestId('reward-terms')).toBeVisible();

    await page.getByTestId('reward-points').fill('75');
    await page.getByTestId('reward-name').fill('Tea-time treat');
    await page.getByTestId('reward-some-tiers').click();
    const tier = page.locator('[data-test^="reward-tier-"]').first();
    const tierName = (await tier.locator('xpath=..').textContent())!.trim();
    await tier.check();
    await expect(page.getByTestId('summary')).toContainText('75 points');
    await expect(page.getByTestId('summary')).toContainText(tierName);
    // In Title Case, as v1.1's Add Claimable Voucher (`voucher-builder.html`, PV-47), in the form and its summary.
    await expect(page.getByTestId('summary')).toContainText('Points to Redeem75 points');
    await expect(page.getByTestId('summary')).toContainText('Last Day to Redeem');
    await expect(page.getByText('Redeem with Points', { exact: true })).toBeVisible();

    // HITL 45: Unlimited by default; two per Member, then a custom three; a last day to redeem.
    await expect(page.getByTestId('reward-per-member-unlimited')).toHaveAttribute('aria-pressed', 'true');
    await page.getByTestId('reward-per-member-2').click();
    await expect(page.getByTestId('summary')).toContainText('Redemptions per Member2');
    await page.getByTestId('reward-per-member-custom').click();
    await expect(page.getByTestId('reward-per-member-number')).toHaveValue('2');
    await page.getByTestId('reward-per-member-number').fill('3');
    // A week on: the seeded Vouchers run 90 days.
    const lastDay = new Date(Date.now() + 7 * 86_400_000).toLocaleDateString('en-CA', { timeZone: 'Asia/Kuala_Lumpur' });
    await page.getByTestId('reward-redeem-until').fill(dmy(lastDay));

    await page.getByTestId('save-reward').click();
    await expect(page).toHaveURL(/\/rewards\/\d+$/);
    // Not the flash: the journeys share one session, and another journey's request can take it first.
    await expect(page.getByTestId('save-state')).toHaveText('No changes');
    await expect(page.getByTestId('summary')).toContainText('75 points');
    await expect(page.getByTestId('reward-per-member-number')).toHaveValue('3');
    await expect(page.getByTestId('reward-redeem-until')).toHaveValue(dmy(lastDay));
    const id = page.url().split('/').pop();

    await open(page, '/rewards');
    await page.getByRole('searchbox').fill('Tea-time');
    await expect(page.getByTestId(`reward-${id}`)).toContainText('Tea-time treat');
    await expect(page.getByTestId(`reward-${id}-tiers`)).toHaveText(tierName);
    await expect(page.getByTestId(`reward-${id}-status`)).toHaveText('Running');
});
