import type { Locator } from '@playwright/test';
import { dmy, expect, malaysianToday, open, test } from '../../fixtures';

/**
 * Loyalty Rules journeys. They save the one programme, one after the other, after every read-only spec (the
 * journeys project); the next run starts from fresh data, so nothing needs putting back.
 */
test.describe.configure({ mode: 'serial' });

/** A count Who Would Move shows, as a number. */
const count = async (locator: Locator): Promise<number> => Number((await locator.textContent())!.replace(/\D/g, ''));

test('staff add a tier from today in the slide-over, and Loyalty Rules shows it', async ({ page }) => {
    await open(page, '/loyalty/edit/tiers');
    await page.getByTestId('add-tier').click();
    await expect(page.getByTestId('tier-sheet-title')).toHaveText('New Tier');
    await expect(page.getByTestId('tier-sheet-place')).toHaveText('New');
    await page.getByTestId('tier-sheet-name').fill('VIP Club');
    await page.getByTestId('tier-sheet-from').fill('6000');
    await page.getByTestId('tier-sheet-earns').fill('2.5');
    await page.getByTestId('tier-sheet-apply').click();
    await expect(page.getByTestId('tier-sheet')).toHaveCount(0);
    await expect(page.getByTestId('tiers')).toContainText('VIP Club');

    // While loyalty is on, a change starts on the first of next month unless today is chosen.
    const startsOn = page.getByTestId('starts-on');
    const today = malaysianToday();

    // A removed tier's Members move at the tier review on the day the change starts; tomorrow, for a change from today.
    // The app's month words: Intl's English "Sept" is "Sep" (v1.1).
    const words = async (day: string) =>
        (await page.evaluate((d) => new Intl.DateTimeFormat(document.documentElement.lang, { dateStyle: 'medium', timeZone: 'UTC' }).format(new Date(d)), day)).replace('Sept', 'Sep');
    const hint = page.getByTestId('removed-tier-hint');
    await expect(hint).toContainText(`give on ${await words((await startsOn.inputValue()).split('/').reverse().join('-'))}.`);
    await startsOn.fill(dmy(today));
    const tomorrow = new Date(`${today}T00:00:00Z`);
    tomorrow.setUTCDate(tomorrow.getUTCDate() + 1);
    await expect(hint).toContainText(`give on ${await words(tomorrow.toISOString().slice(0, 10))}.`);
    await page.getByTestId('save-loyalty').click();

    await expect(page).toHaveURL(/\/loyalty$/);
    await expect(page.getByTestId('tier-VIP_CLUB')).toContainText('VIP Club');
    await expect(page.getByTestId('tier-VIP_CLUB')).toContainText('2.5× earn');
});

test('a tier opens from its link, shows Who Would Move, and its rewards and perk reach What Members See (HITL 40)', async ({ page }) => {
    await open(page, '/loyalty/edit/tiers?tier=GOLD');
    const sheet = page.getByTestId('tier-sheet');
    await expect(sheet).toBeVisible();
    await expect(page.getByTestId('tier-sheet-name')).toHaveValue('Gold');
    // Its place in the ladder, with VIP Club on top since the journey before (v1.1 `edit-tier.html`, HITL 76).
    await expect(page.getByTestId('tier-sheet-place')).toHaveText('Tier 3 of 5');

    // Counts from the server, for the draft: a higher threshold moves Gold's Members down.
    const down = page.getByTestId('tier-moves-down');
    await expect(down).toHaveText(/^\d/);
    const before = await count(down);
    await page.getByTestId('tier-sheet-from').fill('3499');
    await expect.poll(() => count(down)).toBeGreaterThan(before);
    await page.getByTestId('tier-sheet-from').fill('1500');
    await expect.poll(() => count(down)).toBe(before);

    // A Voucher each month and a perk. Nothing is saved until Save Changes.
    await page.getByTestId('tier-sheet-monthly').click();
    const voucher = page.locator('[data-test^="tier-sheet-monthly-"]:not([data-test="tier-sheet-monthly-"])').first();
    const name = (await voucher.textContent())!.trim();
    await voucher.click();
    await page.getByTestId('tier-sheet-perk').fill('Free upsize on drinks');
    await page.getByTestId('tier-sheet-apply').click();
    await expect(sheet).toHaveCount(0);

    await expect(page.getByTestId('tier-2-sum')).toContainText('Free upsize on drinks');
    await page.getByTestId('members-see').getByRole('button', { name: 'Gold', exact: true }).click();
    await expect(page.locator('.wms')).toContainText(`Every month on the 1st: ${name}.`);
    await expect(page.locator('.wms')).toContainText('Free upsize on drinks.');

    const startsOn = page.getByTestId('starts-on');
    await startsOn.fill(dmy(malaysianToday()));
    await page.getByTestId('save-loyalty').click();

    await expect(page).toHaveURL(/\/loyalty$/);
    await expect(page.getByTestId('tier-GOLD-terms')).toHaveText('1.5× earn, Free upsize on drinks');
    await expect(page.getByTestId('loyalty-history').locator('.mac-row').first()).toContainText('Tiers');
});

test('a tier\'s header gives its place in the ladder and links its Members and its rules (HITL 76)', async ({ page }) => {
    await open(page, '/loyalty/tiers/GOLD');
    await expect(page.getByTestId('tier-name')).toHaveText('Gold');
    await expect(page.getByTestId('tier-place')).toHaveText('Tier 3 of 5');
    await expect(page.getByTestId('tier-members-link')).toHaveAttribute('href', '/members?filter%5Btier%5D=GOLD');
    await expect(page.getByTestId('tier-members-link')).toHaveText(/^[\d,]+ members?$/);
    await expect(page.getByTestId('tier-earn-link')).toHaveText('1.5 points per RM 1');

    const qualifies = page.getByTestId('tier-qualifies-link');
    await expect(qualifies).toHaveText('1,500 pts/yr');
    await qualifies.click();
    await expect(page).toHaveURL(/\/loyalty$/);
    await expect(page.getByTestId('tier-GOLD')).toBeVisible();
});

test('staff choose how tiers are counted, and Loyalty Rules words it (HITL 35)', async ({ page }) => {
    await open(page, '/loyalty');
    await expect(page.getByTestId('tier-counting')).toHaveText('12 months, rolling; reviewed every month; move down to the tier they qualify for');

    await page.getByTestId('edit-tiers').click();

    for (const [field, choice] of [
        ['tier-period', 'calendar_year'],
        ['tier-review', 'quarterly'],
        ['tier-move-down', 'one_tier'],
    ]) {
        await page.getByTestId(field).click();
        await page.getByTestId(`${field}-${choice}`).click();
    }

    const startsOn = page.getByTestId('starts-on');
    await startsOn.fill(dmy(malaysianToday()));
    await page.getByTestId('save-loyalty').click();

    await expect(page).toHaveURL(/\/loyalty$/);
    await expect(page.getByTestId('tier-counting')).toHaveText('Calendar year; reviewed every quarter; move down one tier at a time');
    await expect(page.getByTestId('tier-SILVER')).toContainText('500 qualifying points a year');
});

test('What Members See follows the earn rate before saving, and Cancel keeps nothing', async ({ page }) => {
    await open(page, '/loyalty');
    const before = (await page.locator('.wms').textContent())!;

    await page.getByTestId('edit-points').click();
    await page.getByTestId('points-per-ringgit').fill('3');
    await expect(page.locator('.wms')).not.toHaveText(before);

    // Cancel asks first, Leave Without Saving? (F1).
    await page.getByTestId('cancel').click();
    await page.getByTestId('leave-page').click();
    await expect(page).toHaveURL(/\/loyalty$/);
    await expect(page.locator('.wms')).toHaveText(before);
});

test('a change saved for a later day waits, What Members See shows it from that day, and staff cancel it', async ({ page }) => {
    await open(page, '/loyalty/edit/points');
    const day = await page.getByTestId('starts-on').inputValue();
    await page.getByTestId('points-per-ringgit').fill('4');
    await page.getByTestId('save-loyalty').click();

    await expect(page).toHaveURL(/\/loyalty$/);
    await expect(page.getByTestId('waiting-change')).toContainText('Points for each RM1 spent');
    const now = (await page.locator('.wms').textContent())!;
    await expect(page.locator('.wms')).not.toContainText('earn 4 points');
    await page.getByTestId('see-when').getByRole('button', { name: /^From / }).click();
    await expect(page.locator('.wms')).toContainText('earn 4 points');

    // The form starts from the change waiting, on its day.
    await page.getByTestId('edit-points').click();
    await expect(page.getByTestId('waiting-note')).toBeVisible();
    await expect(page.getByTestId('starts-on')).toHaveValue(day);
    await expect(page.getByTestId('points-per-ringgit')).toHaveValue('4');
    await page.getByTestId('cancel').click();

    await page.getByTestId('cancel-change').click();
    await page.getByTestId('confirm-cancel-change').click();
    await expect(page.getByTestId('waiting-change')).toHaveCount(0);
    await expect(page.locator('.wms')).toHaveText(now);
});

test('staff choose where Members earn and spend, and turn off claiming vouchers with points (HITL 37)', async ({ page }) => {
    await open(page, '/loyalty');
    await expect(page.getByTestId('earn-where')).toHaveText('1 point for each RM1 spent at POS, Mini Program, Mobile App');
    await expect(page.getByTestId('points-to-voucher')).toHaveText('On');

    await page.getByTestId('edit-points').click();
    // Earning at the POS only; What Members See follows the form before it is saved.
    await page.getByTestId('earn-channels-mini_program').click();
    await page.getByTestId('earn-channels-app').click();
    await expect(page.getByTestId('earn-channels-pos')).toHaveAttribute('aria-pressed', 'true');
    // One line says where (PV-46), with no expiry line.
    await expect(page.locator('.wms')).toContainText(/Collect points at POS\. Spend them as cash off at [^.]+, or on vouchers in the Mobile App\./);
    await expect(page.locator('.wms')).not.toContainText('expire');
    // Points pay at most half an order, in the mini program only. The POS is never offered.
    await expect(page.getByTestId('spend-channels-pos')).toHaveCount(0);
    await page.getByTestId('spend-max-share').fill('50');
    await page.getByTestId('spend-channels-app').click();
    await expect(page.locator('.wms')).toContainText('Collect points at POS. Spend them as cash off at Mini Program, or on vouchers in the Mobile App.');
    // The switch card is what staff click: its checkbox is drawn as the switch.
    await page.locator('.switch-card', { has: page.getByTestId('points-to-voucher') }).click();
    await expect(page.getByTestId('points-to-voucher')).not.toBeChecked();
    await expect(page.locator('.wms')).toContainText('Collect points at POS. Spend them as cash off at Mini Program.');
    await expect(page.locator('.wms')).not.toContainText('on vouchers');

    // Nowhere to spend is refused, naming the field.
    await page.getByTestId('spend-channels-mini_program').click();
    const startsOn = page.getByTestId('starts-on');
    await startsOn.fill(dmy(malaysianToday()));
    await page.getByTestId('save-loyalty').click();
    await expect(page.getByText('Choose at least one place to spend points as cash.')).toBeVisible();
    await page.getByTestId('spend-channels-mini_program').click();
    await page.getByTestId('save-loyalty').click();

    await expect(page).toHaveURL(/\/loyalty$/);
    await expect(page.getByTestId('earn-where')).toHaveText('1 point for each RM1 spent at POS');
    await expect(page.getByTestId('spend-where')).toContainText('up to 50% of an order at Mini Program');
    await expect(page.getByTestId('points-to-voucher')).toHaveText('Off');
    await expect(page.getByTestId('loyalty-history').locator('.mac-row').first()).toContainText('Where members earn, Most of an order points can pay, Where members spend points as cash, Claiming vouchers with points');

    await open(page, '/rewards');
    await expect(page.getByTestId('points-to-voucher-off')).toContainText('Members cannot claim vouchers with points now');
});

test('Related Reward Pages open the referral rules, the reward Automations and Points-to-voucher (LR-15)', async ({ page }) => {
    await open(page, '/loyalty');
    const related = page.getByTestId('related-pages');
    await expect(related.locator('.vrow-go .mac-row-k')).toHaveText(['Refer a Friend', 'Birthday Treat', 'Complete Your Profile', 'Points to Voucher']);
    await expect(page.getByTestId('referrals-link')).toHaveAttribute('href', '/referrals/rules');
    await expect(page.getByTestId('birthday-link')).toHaveAttribute('href', /^\/automations\/(\d+|build\?trigger=birthday)$/);
    await expect(page.getByTestId('profile-link')).toHaveAttribute('href', /^\/automations\/(\d+|build\?trigger=profile_completed)$/);

    await page.getByTestId('rewards-link').click();
    await expect(page).toHaveURL(/\/rewards$/);
});

test('a Points In and Out row opens its figure\'s page over the same dates (LR-2)', async ({ page }) => {
    await open(page, '/loyalty/analytics?period=91');
    await page.getByTestId('flow-used').locator('td').nth(1).click();
    await expect(page).toHaveURL(/\/loyalty\/performance\/points-used\?period=91$/);

    await open(page, '/loyalty/analytics?period=91');
    await page.getByTestId('flow-link-net').click();
    await expect(page).toHaveURL(/\/loyalty\/performance\/points-outstanding\?period=91$/);
});

// Last: the other journeys read What Members See in "points".
test('staff name points, and What Members See says them that way (HITL 36)', async ({ page }) => {
    await open(page, '/loyalty');
    await expect(page.getByTestId('points-name')).toHaveText('"point" / "points"');

    await page.getByTestId('edit-points').click();
    await page.getByTestId('points-name-one').fill('bean');
    await page.getByTestId('points-name-many').fill('beans');
    // What Members See follows the form before it is saved; v1.1's has no expiry line (PV-46).
    await expect(page.locator('.wms')).toContainText('Collect beans at');
    const startsOn = page.getByTestId('starts-on');
    await startsOn.fill(dmy(malaysianToday()));
    await page.getByTestId('save-loyalty').click();

    await expect(page).toHaveURL(/\/loyalty$/);
    await expect(page.getByTestId('points-name')).toHaveText('"bean" / "beans"');
    await expect(page.locator('.wms')).toContainText('You earn 1 bean for each RM1 you spend.');
    await expect(page.locator('.wms')).toContainText('Collect beans at');
    await expect(page.locator('.wms')).not.toContainText('expire');
});

test("Loyalty Rules' tiers wear v1.1's swatches by their place in the ladder: bronze, silver, gold, platinum (PV-45)", async ({ page }) => {
    await open(page, '/loyalty');
    const swatches = page.locator('.mac-row-k .swatch');
    await expect(swatches.first()).toBeVisible();
    const colours = await swatches.evaluateAll((all) => all.map((one) => getComputedStyle(one).backgroundColor));
    const want = ['rgb(176, 122, 74)', 'rgb(154, 160, 171)', 'rgb(217, 166, 40)', 'rgb(91, 107, 134)'];

    expect(colours.length).toBeGreaterThan(0);
    colours.forEach((colour, index) => expect.soft(colour, `tier ${index + 1}`).toBe(want[index] ?? 'rgb(154, 154, 166)'));
});
