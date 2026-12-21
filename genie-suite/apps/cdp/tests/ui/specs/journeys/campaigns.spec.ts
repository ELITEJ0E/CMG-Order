import { expect, open, seeded, test } from '../../fixtures';

/**
 * The Campaign builder (CDP prototype v1.1 `add-campaign.html`, `campaign-builder.html`, K5): a goal, then a step at a
 * time. Continue stops on what is missing, Review lists it and keeps the main button off, and Save as Draft keeps it
 * under Drafts. It runs after every read-only spec (the journeys project); the next run starts from fresh data.
 */
test('staff pick a goal and build step by step: Continue stops on what is missing, Review lists it, and it saves a draft', async ({ page }) => {
    await open(page, '/campaigns/create');
    await expect(page.getByTestId('use-goal')).toBeDisabled();
    await page.getByTestId('goal-menu_item').click();
    await page.getByTestId('use-goal').click();

    await expect(page).toHaveURL(/\/campaigns\/build\?goal=menu_item/);
    await expect(page.getByTestId('step-meta')).toHaveText('Step 1 of 6');
    await expect(page.getByTestId('goal-name')).toHaveText('Promote a menu item');
    await expect(page.getByTestId('save-state')).toHaveText('Not saved yet');

    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 2 of 6');

    // Promote a menu item pre-fills no Segment (deviations.md, W13): Continue stays on Who and says so in the server's words.
    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 2 of 6');
    await expect(page.locator('.fld-err').first()).toContainText('Choose a segment.');

    // Review lists what is missing and keeps Send off, saying why.
    await page.getByTestId('step-6').click();
    // Left with something missing, Who is marked so; the step you are on shows as current instead.
    await expect(page.getByTestId('step-2')).toHaveClass(/miss/);
    await expect(page.getByTestId('review-fixes')).toContainText('Choose a segment.');
    await expect(page.getByTestId('launch')).toBeDisabled();
    await expect(page.getByTestId('why-off')).toBeVisible();

    await page.getByTestId('save-draft').click();
    await expect(page).toHaveURL(/\/campaigns\/\d+\/build$/);
    await expect(page.getByTestId('save-state')).toHaveText('Draft saved');
});

test('each goal from the picker opens with its own name, its Segment and its Beely starter (CP-9, CP-10)', async ({ page }) => {
    // [goal, Segment (none: Choose a segment), starter (none: its channel is push alone), name]
    const goals: [string, string | null, string | null, string][] = [
        ['win_back', 'Lapsing', 'We miss you', 'Win Back Lapsing'],
        ['first_timers', 'New members with one order', 'Come back soon', 'Second Visit Weekly'],
        ['regulars', 'Weekly Regulars', 'Reminder', 'Regulars Double Points'],
        ['quiet_time', 'Orders at Tea (3pm to 5pm)', 'Tea-time offer', 'Tea-Time Boost'],
        ['average_spend', 'Active members', 'Reminder', 'Bigger Basket Week'],
        // No menu category names yet, so no "Buys from" Segment (deviations.md).
        ['menu_item', null, 'New on the menu', 'New Item Launch'],
        // The goal's outlet narrows it to those who prefer that outlet (deviations.md).
        ['one_outlet', 'All consented members', 'We miss you', 'Outlet Comeback'],
        ['festive', 'Active members', 'Festive greetings', 'Christmas Feast'],
        ['announcement', 'All consented members', null, 'Announcement'],
    ];
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));

    for (const [goal, segment, starter, name] of goals) {
        await open(page, '/campaigns/create');
        await page.getByTestId(`goal-${goal}`).click();
        await page.getByTestId('use-goal').click();
        await expect(page).toHaveURL(new RegExp(`/campaigns/build\\?goal=${goal}`));
        await expect(page.getByTestId('campaign-name'), goal).toHaveValue(name);

        await page.getByTestId('step-2').click();
        await expect(page.getByTestId('segment'), goal).toContainText(segment ?? 'Choose a segment');

        if (starter !== null) {
            await page.getByTestId('step-4').click();
            const tabs = page.getByTestId('message-tab');

            if (await tabs.isVisible()) {
                await tabs.getByText('WhatsApp', { exact: true }).click();
            }

            await expect(page.getByTestId('template'), goal).toContainText(starter);
        }
    }

    expect(errors).toEqual([]);
});

test('a goal pre-fills its Segment and its Beely starter, and No voucher swaps the starter for the message-only one and back (CP-9, CP-10, CP-11)', async ({ page }) => {
    await open(page, '/campaigns/create');
    await page.getByTestId('goal-average_spend').click();
    await page.getByTestId('use-goal').click();
    await expect(page).toHaveURL(/\/campaigns\/build\?goal=average_spend/);

    await page.getByTestId('step-2').click();
    await expect(page.getByTestId('segment')).toContainText('Active members');

    const template = async (name: string) => {
        await page.getByTestId('step-4').click();
        await page.getByTestId('message-tab').getByText('WhatsApp', { exact: true }).click();
        await expect(page.getByTestId('template')).toContainText(name);
    };
    const voucher = async (option: number) => {
        await page.getByTestId('step-3').click();
        await page.getByTestId('voucher').click();
        await page.getByRole('option').nth(option).click();
    };
    await template('Reminder');

    // A voucher, then none: Reminder names the voucher, so the message-only starter takes its place.
    await voucher(1);
    await voucher(0);
    await expect(page.getByTestId('voucher')).toContainText('No voucher: message only');
    await template('No voucher: come by soon');

    // A voucher again puts the goal's own starter back.
    await voucher(1);
    await template('Reminder');
});

test('Use in a Campaign opens the builder on Who with the Segment picked, and its Used In link lists its Campaigns (F3)', async ({ page }) => {
    await open(page, `/segments/${seeded().segment}`);
    const name = (await page.getByTestId('segment-name').textContent())!.trim();

    await page.getByTestId('use-in-campaign').click();
    await expect(page).toHaveURL(new RegExp(`/campaigns/build\\?goal=scratch&segment=${seeded().segment}$`));
    await expect(page.getByTestId('step-meta')).toHaveText(/^Step 2 of \d+$/);
    await expect(page.getByTestId('segment')).toContainText(name);
    await expect(page.locator('[data-sonner-toast]').first()).toContainText(`Segment added: ${name}`);
    // Goal counts as visited, so it shows what it still needs (the Campaign's name), as v1.1 marks it.
    await expect(page.getByTestId('step-1')).toHaveClass(/miss/);

    // Nothing was changed, so leaving asks nothing.
    await open(page, `/segments/${seeded().segment}`);
    await expect(page.getByTestId('used-in-link')).toHaveText(/^\d+ campaigns$/);
    await page.getByTestId('used-in-link').click();
    await expect(page).toHaveURL(new RegExp(`/campaigns\\?segment=${seeded().segment}$`));
    await expect(page.getByTestId('column-segment')).toHaveClass(/is-filtered/);
    await expect(page.getByTestId('clear-filters')).toBeVisible();
    await expect(page.getByTestId(`campaign-${seeded().campaignScheduled}`)).toBeVisible();
    await expect(page.getByTestId(`campaign-${seeded().campaignSent}`)).toBeVisible();

    // An Automation reaches a prebuilt Segment through its trigger: Birthday Treat, on Birthday This Month.
    await open(page, `/segments/${seeded().segmentAutomated}`);
    await expect(page.getByTestId('used-in-automation-link')).toHaveText('Birthday Treat');
    await expect(page.getByTestId(`used-in-automation-${seeded().automationSent}`)).toContainText('Each trigger');
});

test('a draft\'s page shows what is set so far, and a row not set opens its step in the builder', async ({ page }) => {
    await open(page, `/campaigns/${seeded().campaignDraft}`);
    await expect(page.getByTestId('campaign-status')).toHaveText('Draft');
    await expect(page.getByTestId('record-links')).toHaveCount(0);
    await expect(page.getByTestId('draft-row-goal')).toContainText('Win back lapsing members');
    await expect(page.getByTestId('draft-row-message')).toContainText('SMS');
    await expect(page.getByTestId('draft-summary')).toContainText('of 5 steps');

    // When is not set: its row opens the builder on When.
    await page.getByTestId('draft-row-when').click();
    await expect(page).toHaveURL(/\/campaigns\/\d+\/build\?step=4$/);
    await expect(page.getByTestId('step-meta')).toHaveText('Step 5 of 6');
});

test('Edit opens a scheduled Campaign at Review with its goal fixed, and Save Changes puts the change onto its send', async ({ page }) => {
    await open(page, `/campaigns/${seeded().campaignScheduled}`);
    await page.getByTestId('edit-campaign').click();

    await expect(page).toHaveURL(/\/campaigns\/\d+\/build$/);
    await expect(page.getByTestId('step-meta')).toHaveText('Step 6 of 6');
    await expect(page.getByTestId('launch')).toHaveText('Save Changes');
    await expect(page.getByTestId('save-draft')).toHaveCount(0);

    await page.getByTestId('step-1').click();
    await expect(page.getByTestId('editing-note')).toContainText('Changes apply from the next send');
    await expect(page.getByTestId('change-goal')).toHaveCount(0);
    await page.locator('#campaign-name').fill('Weekend Win Back, Edited');

    await page.getByTestId('step-5').click();
    await expect(page.getByTestId('when-now')).toHaveCount(0);

    await page.getByTestId('step-6').click();
    await page.getByTestId('launch').click();
    await expect(page).toHaveURL(/\/campaigns\/\d+$/);
    await expect(page.getByTestId('campaign-name')).toHaveText('Weekend Win Back, Edited');
});

test('Delete Draft asks first, and Keep It leaves the draft', async ({ page }) => {
    await open(page, `/campaigns/${seeded().campaignDraft}`);
    await page.getByTestId('delete-draft').click();
    await expect(page.getByTestId('delete-dialog')).toContainText('This cannot be undone.');
    await page.getByRole('button', { name: 'Keep It' }).click();
    await expect(page.getByTestId('delete-dialog')).toHaveCount(0);
    await expect(page.getByTestId('campaign-status')).toHaveText('Draft');
});

test('a scheduled Campaign sends a test from its First Message, to the Test Phones preselected', async ({ page }) => {
    await open(page, `/campaigns/${seeded().campaignScheduled}`);
    await page.getByTestId('send-test').click();
    await expect(page.getByTestId('test-form')).toContainText('via SMS');
    await page.getByRole('button', { name: 'Cancel' }).click();
    await expect(page.getByTestId('test-form')).toHaveCount(0);
});

test('All Campaigns tabs by status, searches by name, and a draft opens in the builder', async ({ page }) => {
    await open(page, '/campaigns');
    await expect(page.getByTestId('campaigns-card')).toBeVisible();
    const all = Number(await page.getByTestId('result-count').textContent().then((text) => text?.match(/\d+/)?.[0] ?? '0'));

    await page.getByTestId('tab-scheduled').click();
    await expect(page.getByTestId(`campaign-${seeded().campaignScheduled}`)).toBeVisible();
    await expect(page.getByTestId(`campaign-${seeded().campaignDraft}`)).toHaveCount(0);

    await page.getByTestId('tab-all').click();
    await page.getByTestId('list-search').fill('no campaign is called this');
    await expect(page.getByTestId('no-campaigns')).toBeVisible();
    await page.getByTestId('list-search').fill('');
    await expect(page.getByTestId('result-count')).toContainText(String(all));

    await page.getByTestId('tab-draft').click();
    await page.getByTestId(`campaign-${seeded().campaignDraft}`).click();
    await expect(page).toHaveURL(/\/campaigns\/\d+\/build$/);
});

test('Pause holds a sending Campaign, its toast naming it with Undo, which resumes it silently (CP-29)', async ({ page }) => {
    await open(page, `/campaigns/${seeded().campaignSending}`);
    const live = page.getByTestId('live-send');
    await expect(live).toContainText('Sending');

    await live.getByTestId('pause').click();
    await expect(page.getByTestId('campaign-status')).toHaveText('Paused');
    await expect(live).toContainText('Held messages go out when you resume.');
    const paused = page.locator('[data-sonner-toast]').filter({ hasText: 'New Menu Launch paused. No new sends until you resume.' });
    await paused.getByRole('button', { name: 'Undo' }).click();
    await expect(page.getByTestId('campaign-status')).toHaveText('Running');
    // Undo is silent, as v1.1's: no toast of its own.
    await expect(page.locator('[data-sonner-toast]').filter({ hasText: 'New Menu Launch resumed' })).toHaveCount(0);
});

test('a paused Campaign resumes from its live card; an ended one has nothing to pause or end', async ({ page }) => {
    await open(page, `/campaigns/${seeded().campaignPaused}`);
    await expect(page.getByTestId('campaign-status')).toHaveText('Paused');
    await page.getByTestId('live-send').getByTestId('resume').click();
    await expect(page.getByTestId('campaign-status')).toHaveText('Running');
    await expect(page.locator('[data-sonner-toast]').filter({ hasText: 'Come Back Treat resumed' }).getByRole('button', { name: 'Undo' })).toBeVisible();

    await open(page, `/campaigns/${seeded().campaignEnded}`);
    await expect(page.getByTestId('campaign-status')).toHaveText('Ended');
    await expect(page.getByTestId('end-campaign')).toHaveCount(0);
    await expect(page.getByTestId('live-send')).toHaveCount(0);
});

test('the links row: the goal filters All Campaigns, and a self-promote Campaign names its voucher\'s kind (CP-20, CP-21)', async ({ page }) => {
    await open(page, `/campaigns/${seeded().campaignSelfPromote}`);
    await expect(page.getByTestId('voucher-link')).toHaveAttribute('title', /^Open voucher \(.+\)$/);
    await expect(page.getByTestId('message-only')).toHaveCount(0);

    await page.getByTestId('goal-link').click();
    await expect(page).toHaveURL(/\/campaigns\?goal=sign_ups/);
    await expect(page.getByTestId(`campaign-${seeded().campaignSelfPromote}`)).toBeVisible();
    await expect(page.getByTestId(`campaign-${seeded().campaignSent}`)).toHaveCount(0);
});

test('WhatsApp failures: the tray ranks why, What Each Reason Means explains and closes with Escape, and View N Failed Members lists them (CP-27)', async ({ page }) => {
    await open(page, `/campaigns/${seeded().campaignWhatsapp}`);
    await page.getByTestId('tab-breakdown').click();

    const row = page.getByTestId('channel-row-whatsapp');
    await expect(row).toContainText('4');
    const tray = page.getByTestId('failure-tray');
    await expect(tray).toBeHidden();
    await row.click();
    await expect(row).toHaveAttribute('aria-expanded', 'true');
    await expect(tray).toBeVisible();

    // Ranked: the commonest first, each with its share.
    const reasons = tray.getByTestId('failure-reasons').locator('tbody tr');
    await expect(reasons).toHaveCount(3);
    await expect(reasons.nth(0)).toContainText('Number not on WhatsApp');
    await expect(reasons.nth(0)).toContainText('2');
    await expect(reasons.nth(0)).toContainText('50');
    await expect(tray.getByTestId('failure-reasons')).toContainText('Wrong or inactive number');
    await expect(tray.getByTestId('failure-reasons')).toContainText("Held back by Meta's marketing limit");

    await tray.getByTestId('failure-help').click();
    const help = page.getByTestId('failure-help-dialog');
    await expect(help).toBeVisible();
    await expect(help.getByTestId('failure-meaning-not_on_whatsapp')).toContainText('The phone number has no WhatsApp account');
    await expect(help.getByTestId('failure-meaning-wrong_number')).toContainText('The number is wrong, incomplete or no longer in use');
    await page.keyboard.press('Escape');
    await expect(help).toHaveCount(0);
    // Escape closes the dialog only: the tray stays open under it.
    await expect(tray).toBeVisible();

    const link = tray.getByTestId('failed-members');
    await expect(link).toHaveText('View 4 Failed Members');
    await link.click();
    await expect(page).toHaveURL(new RegExp(`/members\\?whatsappFailed=${seeded().campaignWhatsapp}`));
    await expect(page.getByTestId('failed-campaign')).toContainText('WhatsApp failed: Lunch Rush Reminder');
    await expect(page.getByTestId('result-count')).toContainText('Showing 4 of');
    await expect(page.getByTestId('members-card').locator('tbody tr')).toHaveCount(4);

    // Its chip clears it, back to every Member.
    await page.getByTestId('failed-campaign').getByRole('button', { name: 'Show all members' }).click();
    await expect(page).not.toHaveURL(/whatsappFailed/);
    await expect(page.getByTestId('failed-campaign')).toHaveCount(0);
});

test('the funnel\'s drop line closes its brackets around the count, as v1.1\'s "(5)" (CP-24, CP-36)', async ({ page }) => {
    for (const path of [`/campaigns/${seeded().campaignSent}`, `/automations/${seeded().automationSent}`]) {
        await open(page, path);
        const drop = page.getByTestId('funnel-drop').filter({ hasText: 'did not order' }).first();
        await expect(drop).toContainText(/did not order \(\d+\)/);
        // The words, the brackets and the count are one line of text, not spaced flex items.
        await expect(drop.locator(':scope > span')).toHaveCSS('display', 'inline');
    }
});

// Last, since it takes the seeded scheduled Campaign back to a draft.
test('Cancel Send takes a scheduled Campaign back to Drafts, its toast leading to All Campaigns (CP-29)', async ({ page }) => {
    await open(page, `/campaigns/${seeded().campaignScheduled}`);
    await page.getByTestId('cancel-send').click();
    await page.getByTestId('cancel-confirm').click();
    const toast = page.locator('[data-sonner-toast]').filter({ hasText: 'Send cancelled. The campaign is under Drafts.' });
    await toast.getByRole('button', { name: 'All Campaigns' }).click();
    await expect(page).toHaveURL(/\/campaigns$/);
});
