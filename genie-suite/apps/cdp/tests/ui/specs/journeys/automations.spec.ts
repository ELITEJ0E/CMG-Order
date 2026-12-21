import { expect, open, seeded, test } from '../../fixtures';

/**
 * The builder's automation mode (CDP prototype v1.1 `campaign-builder.html` with `auto`, K8b): New Automation picks a
 * trigger with none yet, a step at a time beside the Flow; Edit opens one at Review with its trigger locked and Save
 * Changes off until something changes; Make It Automatic opens the Lapsed member Automation from a Win Back Campaign.
 * All Automations (`auto-campaigns.html`, K8c) turns one off after asking, with Undo, and sets up a trigger with none;
 * an Automation that has sent (`auto.html?a=birthday`) shows this month's figures, the same on every card, its
 * Breakdown and its Set-up.
 * It runs after every read-only spec (the journeys project); the next run starts from fresh data.
 */
test('Add Automation offers the triggers with none yet, Continue stops until one is picked, and the Flow fills in', async ({ page }) => {
    await open(page, '/automations');
    await page.getByTestId('add-automation').click();

    await expect(page).toHaveURL(/\/automations\/build$/);
    await expect(page.getByTestId('step-meta')).toHaveText('Step 1 of 5');
    // Welcome New Members and Birthday Treat are set up already.
    await expect(page.getByTestId('trigger-welcome')).toHaveCount(0);
    await expect(page.getByTestId('trigger-birthday')).toHaveCount(0);
    await expect(page.getByTestId('flow-trigger')).toContainText('Not set');

    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 1 of 5');
    await expect(page.locator('.fld-err').first()).toContainText('Choose what starts it.');

    await page.getByTestId('trigger-first_order').click();
    await expect(page.getByTestId('flow-trigger')).toContainText('After first order');
    await expect(page.getByTestId('flow-wait')).not.toContainText('Not set');

    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 2 of 5');
    await expect(page.getByTestId('audience')).toBeVisible();
    await expect(page.getByTestId('flow-card')).toBeVisible();

    // Review: the Flow with an Edit on each box, and the button that turns it on.
    await page.getByTestId('step-5').click();
    await expect(page.getByTestId('review')).toBeVisible();
    await expect(page.getByTestId('launch')).toHaveText('Turn On Automation');
    await page.getByTestId('edit-who').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 2 of 5');
});

test('Edit opens an Automation at Review with its trigger locked, and Save Changes waits for a change', async ({ page }) => {
    // The one seeded off, which no other journey switches: they run side by side.
    await open(page, `/automations/${seeded().automationOff}`);
    await page.getByTestId('edit').click();

    await expect(page).toHaveURL(/\/automations\/\d+\/build$/);
    await expect(page.getByTestId('step-meta')).toHaveText('Step 5 of 5');
    await expect(page.getByTestId('edit-notice')).toBeVisible();
    await expect(page.getByTestId('launch')).toHaveText('Save Changes');
    await expect(page.getByTestId('launch')).toBeDisabled();
    await expect(page.getByTestId('why-off')).toHaveText('Change something to save.');

    await page.getByTestId('step-1').click();
    await expect(page.getByTestId('trigger-locked')).toContainText('Reached a new tier');
    await expect(page.getByTestId('triggers')).toHaveCount(0);
    await page.getByTestId('name').fill('Welcome to Your Next Tier');

    await page.getByTestId('step-5').click();
    await expect(page.getByTestId('launch')).toBeEnabled();
    await page.getByTestId('launch').click();
    await expect(page).toHaveURL(/\/automations\/\d+$/);
    // Saved, and still off: Save Changes leaves it as it was.
    await expect(page.getByText('Changes saved. It stays off until you turn it on.')).toBeVisible();
});

test('Make It Automatic from a Win Back Campaign opens the Lapsed member Automation at Review and turns it on', async ({ page }) => {
    await open(page, `/campaigns/${seeded().campaignSent}`);
    await expect(page.getByTestId('make-automatic-row')).toContainText('Sets up the Lapsed member automation with this message.');
    await page.getByTestId('make-automatic').click();

    await expect(page).toHaveURL(/\/automations\/build\?from=\d+$/);
    await expect(page.getByTestId('step-meta')).toHaveText('Step 5 of 5');
    await expect(page.getByTestId('flow-trigger')).toContainText('Lapsed member');
    await expect(page.getByTestId('flow-sms')).not.toHaveClass(/off/);
    await expect(page.getByTestId('launch')).toHaveText('Turn On Automation');

    await page.getByTestId('launch').click();
    await expect(page).toHaveURL(/\/automations\/\d+$/);

    // On now: the Campaign's Make It Automatic updates it.
    await open(page, `/campaigns/${seeded().campaignSent}`);
    await expect(page.getByTestId('make-automatic-row')).toContainText('Updates');

    // Its Automation opens in the slide-in, as v1.1's `autoLink` does.
    await page.getByTestId('make-automatic-automation').click();
    await expect(page).toHaveURL(/[?&]preview=automation%3A\d+/);
    await expect(page.getByTestId('record-slide-in')).toBeVisible();
    await expect(page.getByTestId('record-slide-in').locator('.rec-loading')).toHaveCount(0, { timeout: 15_000 });
});

test('Turning an Automation off asks first and can be undone from its toast; turning it on asks nothing', async ({ page }) => {
    const id = seeded().automation;
    await open(page, '/automations');
    await expect(page.getByTestId(`automation-status-${id}`)).toHaveText('On');

    // Keep On leaves it on.
    await page.getByTestId(`automation-switch-${id}`).click();
    const dialog = page.getByTestId('turn-off-dialog');
    await expect(dialog).toContainText(/Turn off .+\?/);
    await expect(dialog).toContainText('No new messages will be sent and queued messages will be cancelled.');
    await dialog.getByRole('button', { name: 'Keep On' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(page.getByTestId(`automation-status-${id}`)).toHaveText('On');

    await page.getByTestId(`automation-switch-${id}`).click();
    await page.getByTestId('turn-off-confirm').click();
    await expect(page.getByTestId(`automation-status-${id}`)).toHaveText('Off');
    const toast = page.locator('[data-sonner-toast]').filter({ hasText: 'is off. Queued messages were cancelled.' });
    await toast.getByRole('button', { name: 'Undo' }).click();
    await expect(page.getByTestId(`automation-status-${id}`)).toHaveText('On');

    // On its page: off through the same question, its schedule paused, and on again at once.
    await open(page, `/automations/${id}`);
    await page.getByTestId('turn-off').click();
    await page.getByTestId('turn-off-confirm').click();
    await expect(page.getByTestId('automation-status')).toHaveText('Off');
    await expect(page.getByTestId('automatic-schedule')).toContainText('Paused. No messages will send while turned off.');
    await page.getByTestId('turn-on').click();
    await expect(page.getByTestId('automation-status')).toHaveText('On');
    await expect(page.locator('[data-sonner-toast]').filter({ hasText: 'turned on.' })).toBeVisible();
});

test('Not Set Up lists the triggers with no Automation, and Set Up opens the builder on that trigger', async ({ page }) => {
    await open(page, '/automations');
    const notSetUp = page.getByTestId('not-set-up');
    // Welcome and Birthday Treat are on and New Tier off: all are set up.
    await expect(notSetUp.getByTestId('not-set-up-welcome')).toHaveCount(0);
    await expect(notSetUp.getByTestId('not-set-up-birthday')).toHaveCount(0);
    await expect(notSetUp.getByTestId('not-set-up-tier_up')).toHaveCount(0);
    await expect(notSetUp.getByTestId('not-set-up-points_expiring')).toContainText('Points expiring');

    await notSetUp.getByTestId('set-up-points_expiring').click();
    await expect(page).toHaveURL(/\/automations\/build\?trigger=points_expiring$/);
    await expect(page.getByTestId('flow-trigger')).toContainText('Points expiring');
});

test('An Automation that has sent shows this month\'s figures alike on each card, its Breakdown and its Set-up', async ({ page }) => {
    const id = seeded().automationSent;
    await open(page, `/automations/${id}`);
    await expect(page.getByTestId('record-links')).not.toContainText('Message only');
    await expect(page.getByTestId('voucher-link')).toContainText('Birthday RM10 Off');

    // The trend ends where Cost and Return, By Trigger Month and All Automations' row do.
    const sales = (await page.getByTestId('cost-sales').locator('b').textContent())!.trim();
    expect(sales).toMatch(/^RM\s[1-9]/);
    // The page hides a one-point trend: when the last Closed Day is the 1st, the month has no trend to read.
    const asOfDay = Number((await page.getByTestId('figures-as-of').textContent())!.match(/as of (\d+) /)![1]);

    if (asOfDay >= 2) {
        await expect(page.getByTestId('tile-sales')).toContainText(sales);
    } else {
        await expect(page.getByTestId('automation-trend')).toHaveCount(0);
    }

    await expect(page.getByTestId('cost-discount')).toBeVisible();

    await page.getByTestId('tab-breakdown').click();
    await expect(page.getByTestId('by-month').locator('tbody tr')).toHaveCount(3);
    await expect(page.getByTestId('by-month').locator('tbody tr').first()).toContainText(sales);
    await page.getByTestId('tab-channel').click();
    await expect(page.getByTestId('channel-row-whatsapp')).toBeVisible();
    await expect(page.getByTestId('failure-reasons')).toContainText('WhatsApp');
    await page.getByTestId('tab-recent').click();
    // A missed day's run finds its birthdays too late; a changed birthday no longer holds.
    await expect(page.getByTestId('recent-sends')).toContainText('no longer so');

    await page.getByTestId('tab-setup').click();
    await expect(page.getByTestId('flow-offer')).toContainText('Amount off');
    await expect(page.getByTestId('flow-push')).toContainText('Push Notification, not chosen');
    await expect(page.getByTestId('flow-message')).toContainText('Template: Birthday treat');

    // All Automations gives it to the whole ringgit (v1.1's lists, W12).
    const whole = Math.round(Number(sales.replace(/[^\d.]/g, ''))).toLocaleString('en-MY');
    await open(page, '/automations');
    await expect(page.locator('tr', { has: page.getByTestId(`automation-${id}`) })).toContainText(new RegExp(`RM\\s${whole}(?![\\d.,])`));
});
