import type { Page } from '@playwright/test';
import { dmy, expect, malaysianToday, open, seeded, test } from '../../fixtures';

/**
 * The Voucher builder's six steps (v1.1, W9 VC-19): Offer, Eligibility, Schedule, Limits, Distribution, Review, as
 * `voucher-builder.html`'s. It runs after every read-only spec (the journeys project); the next run starts from fresh
 * data.
 */
test('staff build a Voucher step by step: Continue stops on what is missing, Review sends them back, Save as Draft keeps it, and Create makes it Ready', async ({ page }) => {
    await open(page, '/vouchers/create');
    await expect(page.getByTestId('step-meta')).toHaveText('Step 1 of 6');
    await expect(page.getByTestId('save-state')).toHaveText('Not saved yet');
    await expect(page.getByTestId('cancel')).toHaveCount(0);
    await expect(page.getByTestId('back')).toBeDisabled();
    // The step's question carries no number and no caption (VC-17).
    await expect(page.getByText('What Kind of Offer Is It?', { exact: true })).toBeVisible();

    // Nothing filled in: Continue stays on Offer and says what is missing.
    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 1 of 6');
    await expect(page.locator('.fld-err').first()).toContainText('Enter a voucher name.');

    // The Wallet Preview (v1.1 `walletCard`) follows what is typed: placeholders first, no stage until it is saved.
    const wallet = page.getByTestId('wallet-preview');
    await expect(wallet.getByTestId('wallet-brand')).toContainText('Hungry House');
    await expect(wallet.getByTestId('wallet-title')).toHaveText('Untitled voucher');
    await expect(wallet.getByTestId('wallet-offer')).toHaveText('Choose an offer to preview');
    await expect(wallet.getByTestId('wallet-terms')).toHaveText('Validity not set');
    await expect(wallet.getByTestId('wallet-stage')).toHaveCount(0);
    await expect(wallet.getByTestId('wallet-cta')).toHaveText('Use');

    // v1.1's Offer step: no Description; Amount Off is picked, with v1.1's hint on minimum spend once it has a value.
    await expect(page.getByTestId('voucher-description')).toHaveCount(0);
    await expect(page.getByTestId('kind-amount')).toHaveClass(/\bon\b/);
    await page.getByTestId('voucher-name').fill('Step-by-step RM3 off');
    await page.getByTestId('amount').fill('3');
    await expect(page.getByText('Set a minimum spend in Limits to keep it off very small orders.')).toBeVisible();
    await expect(wallet.getByTestId('wallet-title')).toHaveText('Step-by-step RM3 off');
    await expect(wallet.getByTestId('wallet-offer')).toHaveText(/^RM\s?3\.00 off the order$/);
    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 2 of 6');
    await expect(page.getByTestId('step-1')).toHaveClass(/done/);
    await expect(page.getByTestId('who-can-use').getByRole('button', { name: 'All Members' })).toHaveAttribute('aria-pressed', 'true');
    // Order Types as v1.1's chips: a new Voucher starts with none, and needs at least one.
    await expect(page.getByTestId('order-type').getByRole('button')).toHaveText(['Dine-in', 'Pickup', 'Delivery']);
    await expect(page.getByTestId('order-type').getByRole('button', { pressed: true })).toHaveCount(0);
    await expect(page.getByTestId('summary').getByTestId('summary-step-2')).toContainText('pick order types');
    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 2 of 6');
    await expect(page.locator('.fld-err').first()).toContainText('Choose at least one order type.');
    await page.getByTestId('order-type-dine_in').click();
    await page.getByTestId('order-type-pickup').click();
    await expect(page.getByTestId('order-type-dine_in')).toHaveAttribute('aria-pressed', 'true');
    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 3 of 6');

    // Skip ahead to Review: the Schedule, seen and left, is not set, so it cannot be saved yet, and its row goes back
    // to step 3.
    await page.getByTestId('step-6').click();
    await expect(page.getByTestId('save-voucher')).toBeDisabled();
    await expect(page.getByTestId('review')).toContainText('Voucher Details');
    await expect(page.getByTestId('review-ready')).toHaveCount(0);
    await expect(page.getByTestId('step-3')).toHaveClass(/miss/);
    await page.getByTestId('review-fix-3').first().click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 3 of 6');
    await expect(page.locator('.fld-err').first()).toContainText('Choose the first day.');

    const today = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kuala_Lumpur' });
    await page.getByTestId('valid-from').fill(dmy(today));
    await page.getByTestId('valid-until').fill('31/12/2099');
    await expect(wallet.getByTestId('wallet-terms')).toHaveText('Valid until 31 Dec 2099');

    // Save as Draft keeps it unfinished, at this step, and says where it is (v1.1 `saveDraft()`).
    await page.getByTestId('save-draft').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+\/edit$/);
    await expect(page.locator('[data-sonner-toast]').filter({ hasText: 'Draft Step-by-step RM3 off saved to All Vouchers' })).toBeVisible();
    await expect(page.getByTestId('save-state')).toHaveText('Draft saved');
    await expect(page.getByTestId('step-meta')).toHaveText('Step 3 of 6');
    await expect(page.getByTestId('valid-until')).toHaveValue('31/12/2099');

    // Valid For as v1.1's tabs, with To Month End kept for a birthday Automation's Voucher: a count from issue keeps
    // the Voucher's own first and last days to issue.
    const validFor = page.getByTestId('valid-for');
    await expect(validFor.getByRole('button')).toHaveText(['7 Days', '14 Days', '30 Days', '60 Days', 'Fixed Dates', 'To Month End']);
    await expect(validFor.getByRole('button', { name: 'Fixed Dates' })).toHaveAttribute('aria-pressed', 'true');
    await validFor.getByRole('button', { name: '30 Days' }).click();
    await expect(wallet.getByTestId('wallet-terms')).toHaveText('Valid 30 days from issue');
    await expect(page.locator('label[for="valid_until"]')).toHaveText('Last Day to Issue');
    await validFor.getByRole('button', { name: 'Fixed Dates' }).click();
    await expect(wallet.getByTestId('wallet-terms')).toHaveText('Valid until 31 Dec 2099');
    await page.getByTestId('continue').click();
    // Copies per Member is not in v1.1's Caps and Stacking (V8).
    await expect(page.getByTestId('cap-per-member')).toHaveCount(0);
    await page.getByTestId('continue').click();

    // Distribution: Save to Catalogue, Redeem with Points, Direct to Wallet or Promo Code (V12a). One must be chosen.
    await expect(page.getByTestId('step-meta')).toHaveText('Step 5 of 6');
    await expect(page.getByTestId('distribution-points').locator('input')).toBeEnabled();
    await expect(page.getByTestId('distribution-wallet').locator('input')).toBeEnabled();
    await expect(page.getByTestId('distribution-promo_code').locator('input')).toBeEnabled();
    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 5 of 6');
    await expect(page.getByText('Choose how members get this voucher.')).toBeVisible();
    await page.getByTestId('distribution-catalogue').click();
    await page.getByTestId('continue').click();

    await expect(page.getByTestId('step-meta')).toHaveText('Step 6 of 6');
    await expect(page.getByTestId('review-ready')).toContainText('Ready to create. Everything required is set.');
    await expect(page.getByTestId('review')).toContainText('Step-by-step RM3 off');
    await expect(page.getByTestId('save-voucher')).toHaveText('Create Voucher');
    await page.getByTestId('save-voucher').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+$/);
    await expect(page.getByTestId('voucher-stage')).toHaveText('Ready');
    await expect(page.getByTestId('activate-voucher')).toHaveCount(0);
});

test("Direct to Wallet lasts Until Paused or on Fixed Dates, with no last day until paused; created, it is Running from its first day, in every eligible member's Wallet (V11, ADR-049)", async ({ page }) => {
    await open(page, '/vouchers/create');
    const name = `Direct RM4 off ${Date.now()}`;
    await page.getByTestId('voucher-name').fill(name);
    await page.getByTestId('amount').fill('4');
    await page.getByTestId('continue').click();
    await page.getByTestId('order-type-pickup').click();
    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 3 of 6');
    await page.getByTestId('valid-from').fill(dmy(malaysianToday()));
    await page.getByTestId('valid-until').fill('31/12/2099');
    await page.getByTestId('valid-for').getByRole('button', { name: '30 Days' }).click();
    await page.getByTestId('continue').click();
    await page.getByTestId('continue').click();

    // Direct to Wallet turns 30 days from issue into Until Paused, as nothing is issued to count from.
    await expect(page.getByTestId('step-meta')).toHaveText('Step 5 of 6');
    await page.getByTestId('distribution-wallet').click();
    await expect(page.getByTestId('summary')).toContainText('Direct to wallet');
    await page.getByTestId('step-3').click();
    const validFor = page.getByTestId('valid-for');
    await expect(validFor.getByRole('button')).toHaveText(['Until Paused', 'Fixed Dates']);
    await expect(validFor.getByRole('button', { name: 'Until Paused' })).toHaveAttribute('aria-pressed', 'true');
    await expect(page.getByTestId('valid-until')).toHaveCount(0);
    await expect(page.getByTestId('wallet-preview').getByTestId('wallet-terms')).toHaveText('Until paused');

    await page.getByTestId('step-6').click();
    await expect(page.getByTestId('review-ready')).toContainText('Ready to create. Everything required is set.');
    await expect(page.getByTestId('review')).toContainText('Direct to wallet');
    await expect(page.getByTestId('review')).toContainText('Until paused');
    await page.getByTestId('save-voucher').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+$/);
    await expect(page.getByTestId('voucher-stage')).toHaveText('Running');

    // Its pages say it is in Wallets, not in campaigns, and its copies are made at holds.
    await page.getByRole('tab', { name: 'Campaigns' }).click();
    await expect(page.getByTestId('no-campaigns')).toContainText("In members' Wallets, not in campaigns");
    await page.getByRole('tab', { name: 'Issues' }).click();
    await expect(page.getByTestId('voucher-issues')).toContainText('The copies made as orders held it, and any test sends, the latest first');
    await expect(page.getByTestId('no-issues')).toContainText('No copies made yet');

    // In Wallets from its first day, its terms are fixed.
    const id = page.url().match(/\/vouchers\/(\d+)/)![1];
    await open(page, `/vouchers/${id}/edit`);
    await expect(page.getByTestId('locked-notice')).toBeVisible();
    await expect(page.getByTestId('summary')).toContainText('Fixed once in Wallets');
    await expect(page.getByTestId('bar-name')).toHaveText(name);
    await expect(page.locator('.bbar-m')).toHaveText("In members' Wallets, 0 copies made");
});

test("Promo Code takes one shared code or a batch of unique ones and who can collect it; created, the Voucher runs from its first day, its Codes tab lists the first batch, and Add Codes puts a new batch on top (V12a, ADR-050)", async ({ page }) => {
    await open(page, '/vouchers/create');
    const stamp = Date.now();
    const name = `Promo RM5 off ${stamp}`;
    await page.getByTestId('voucher-name').fill(name);
    await page.getByTestId('amount').fill('5');
    await page.getByTestId('continue').click();
    await page.getByTestId('order-type-pickup').click();
    await page.getByTestId('continue').click();
    await page.getByTestId('valid-from').fill(dmy(malaysianToday()));
    await page.getByTestId('valid-until').fill('31/12/2099');
    await page.getByTestId('continue').click();
    await page.getByTestId('continue').click();

    // v1.1's Promo Code: one shared code first, its Suggest from the name, and a warning while there is no total cap.
    await expect(page.getByTestId('step-meta')).toHaveText('Step 5 of 6');
    await page.getByTestId('distribution-promo_code').click();
    const promo = page.getByTestId('promo-code');
    await expect(promo.getByTestId('promo-kind').getByRole('button', { name: 'Shared Code' })).toHaveAttribute('aria-pressed', 'true');
    await expect(promo.getByTestId('promo-no-cap')).toBeVisible();
    await promo.getByTestId('promo-code-input').fill('ab');
    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 5 of 6');
    await expect(promo.locator('.fld-err')).toHaveText('Use 4 to 16 letters or numbers, no spaces.');
    await promo.getByTestId('promo-suggest').click();
    await expect(promo.getByTestId('promo-code-input')).toHaveValue(`PROMORM5OFF1`);

    // Unique codes: how many, a prefix and a suffix, with examples as typed; and who can collect them.
    await promo.getByTestId('promo-kind').getByRole('button', { name: 'Unique Codes' }).click();
    await promo.getByTestId('promo-count').fill('20');
    await promo.getByTestId('promo-prefix').fill('hh');
    await promo.getByTestId('promo-suffix').fill('my');
    await expect(promo.getByTestId('promo-examples')).toContainText('HHRTDHQSMY');
    await promo.getByTestId('promo-who').getByRole('button', { name: 'New Members Only' }).click();
    await expect(promo.getByTestId('promo-who-hint')).toBeVisible();
    await expect(page.getByTestId('summary')).toContainText('20 unique codes');
    await page.getByTestId('continue').click();

    await expect(page.getByTestId('step-meta')).toHaveText('Step 6 of 6');
    await expect(page.getByTestId('review')).toContainText('Promo code (20 unique codes, e.g. HHRTDHQSMY)');
    await page.getByTestId('save-voucher').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+$/);
    await expect(page.getByTestId('voucher-stage')).toHaveText('Running');
    await expect(page.getByTestId('add-codes')).toBeVisible();

    // Its Codes tab after Terms, and no Campaigns tab: nothing carries it. The first batch of 20, which downloads.
    await expect(page.getByRole('tab')).toHaveText(['Performance', 'Terms', 'Codes', 'Issues']);
    await page.getByRole('tab', { name: 'Codes' }).click();
    const codes = page.getByTestId('voucher-codes');
    await expect(codes.locator('tbody tr')).toHaveCount(1);
    await expect(codes.locator('tbody tr').first()).toContainText('First batch, e.g. HH');
    await expect(codes.locator('tbody tr').first()).toContainText('20');
    await expect(codes.locator('[data-test^="code-batch-download-"]')).toHaveCount(1);

    // Add Voucher Codes: a place, how many and a prefix; the new batch is at the top.
    await page.getByTestId('add-codes').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+\/codes\/create$/);
    // v1.1's page title, Back to the Voucher by its name.
    await expect(page.getByTestId('page-title')).toHaveText('Add Voucher Codes');
    await expect(page.getByTestId('page-back')).toHaveAttribute('aria-label', `Back to ${name}`);
    await expect(page.getByTestId('codes-prefix')).toHaveValue('HH');
    await page.getByTestId('codes-count').fill('');
    await page.getByTestId('create-codes').click();
    await expect(page.locator('.fld-err').first()).toHaveText('Enter how many codes to create.');
    await page.getByTestId('codes-place').click();
    await page.getByTestId('codes-place-instagram').click();
    await page.getByTestId('codes-count').fill('5');
    await page.getByTestId('codes-prefix').fill('ig');
    await page.getByTestId('create-codes').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+\?tab=codes$/);
    await expect(page.getByText('5 codes created; the new batch is at the top of Code Batches.')).toBeVisible();
    await expect(codes.locator('tbody tr')).toHaveCount(2);
    await expect(codes.locator('tbody tr').first()).toContainText('IG (Instagram), e.g. IG');
});

test('a Draft saved on step 1 has its own page: what is set so far, Step N to each missing step, and Continue Editing; then Redeem with Points at Create puts it on sale (V7)', async ({ page }) => {
    await open(page, '/vouchers/create');
    const name = `Draft points RM2 off ${Date.now()}`;
    await page.getByTestId('voucher-name').fill(name);
    await page.getByTestId('save-draft').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+\/edit$/);
    const id = page.url().match(/\/vouchers\/(\d+)\/edit/)![1];

    // Listed as a Draft, its unset terms dashed.
    await open(page, `/vouchers/${id}`);
    await expect(page.getByTestId('voucher-stage')).toHaveText('Draft');
    await expect(page.getByTestId('draft-caption')).toHaveText(/^Saved .+, 4 required fields left$/);
    await expect(page.getByTestId('draft-completed')).toHaveText('1 of 6 steps');
    await expect(page.getByTestId('draft-distribution')).toHaveText('Not set');
    const head = page.locator('.record-head .page-head-acts');
    await expect(head.locator(':scope > *')).toHaveText(['Delete Draft', 'Continue Editing']);
    await expect(page.getByTestId('set-so-far')).toContainText(name);

    // Step 3 opens the builder on Schedule; Continue Editing on the first step still missing something.
    await page.getByTestId('draft-fix-3').first().click();
    await expect(page).toHaveURL(new RegExp(`/vouchers/${id}/edit\\?step=2$`));
    await expect(page.getByTestId('step-meta')).toHaveText('Step 3 of 6');
    await open(page, `/vouchers/${id}`);
    await head.getByTestId('continue-editing').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 1 of 6');
    await expect(page.getByTestId('save-state')).toHaveText('Draft saved');

    await page.getByTestId('amount').fill('2');
    await expect(page.getByTestId('save-state')).toHaveText('Unsaved changes');
    await page.getByTestId('continue').click();
    await page.getByTestId('order-type-pickup').click();
    await page.getByTestId('continue').click();
    await page.getByTestId('valid-from').fill(dmy(malaysianToday()));
    await page.getByTestId('valid-until').fill('31/12/2099');
    await page.getByTestId('continue').click();
    await page.getByTestId('continue').click();

    // Redeem with Points: its points, how often a member may, and a last day, as v1.1's step 5.
    await page.getByTestId('distribution-points').click();
    await page.getByTestId('continue').click();
    await expect(page.getByText('Enter points to redeem.')).toBeVisible();
    await expect(page.getByText("Spending points never lowers a member's tier.")).toBeVisible();
    await expect(page.getByTestId('redemptions-per-member-1')).toHaveAttribute('aria-pressed', 'true');
    await page.getByTestId('points').fill('300');
    await expect(page.getByTestId('summary')).toContainText('300 points, 1 per member');
    await page.getByTestId('continue').click();
    await expect(page.locator('.review-row', { hasText: 'Distribution' })).toContainText('Redeem with points (300 points, 1 per member)');
    await page.getByTestId('save-voucher').click();
    await expect(page).toHaveURL(new RegExp(`/vouchers/${id}$`));
    await expect(page.getByTestId('flash-status')).toContainText(`Voucher ${name} created.`);

    // On sale as a Reward: Edit Terms shows the way, read only, with the Reward to change in Points-to-voucher.
    await open(page, `/vouchers/${id}/edit`);
    await page.getByTestId('step-5').click();
    await expect(page.getByTestId('distribution-shown')).toContainText('Redeem with points');
    await expect(page.getByTestId('distribution-shown')).toContainText(`${name} 300 points`);
    await expect(page.getByTestId('save-draft')).toHaveCount(0);
});

test('Who Can Use It is All Members, some tiers or some Segments, with the Members who can use it today; Usable at is the Mobile App; Review and the Voucher page read them back (V3, V9)', async ({ page }) => {
    await open(page, '/vouchers/create');
    // v1.1's Voucher Name has no placeholder.
    await expect(page.getByTestId('voucher-name')).not.toHaveAttribute('placeholder');
    await page.getByTestId('voucher-name').fill('Members only RM2 off');
    await page.getByTestId('amount').fill('2');
    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 2 of 6');

    const who = page.getByTestId('who-can-use');
    const count = page.getByTestId('who-count');
    const eligibility = page.getByTestId('summary').getByTestId('summary-step-2');
    await expect(who.getByRole('button')).toHaveText(['All Members', 'Tiers', 'Segments']);
    await expect(count).toHaveText(/^[\d,]+ members can use it today\.$/);
    await expect(eligibility).toContainText('All members');

    // Usable at: one card, the Mobile App, picked and not to be changed (PD-2).
    await expect(page.getByTestId('usable-at').getByRole('button')).toHaveCount(1);
    await expect(page.getByTestId('usable-at-app')).toContainText('Mobile App');
    await expect(page.getByTestId('usable-at-app')).toBeDisabled();
    await expect(page.getByTestId('usable-at-app')).toHaveAttribute('aria-pressed', 'true');

    // Tiers: the programme's, at least one.
    await who.getByRole('button', { name: 'Tiers' }).click();
    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 2 of 6');
    await expect(page.locator('.fld-err').first()).toContainText('Choose at least one tier.');
    const tier = page.getByTestId('who-tiers').getByRole('button').last();
    const tierName = (await tier.innerText()).trim();
    await tier.click();
    await expect(tier).toHaveAttribute('aria-pressed', 'true');
    await expect(count).toHaveText(/^[\d,]+ members can use it today\.$/);
    await expect(eligibility).toContainText(`${tierName} members`);

    // Segments: a tag combobox, each with its Members.
    await who.getByRole('button', { name: 'Segments' }).click();
    await page.getByTestId('continue').click();
    await expect(page.locator('.fld-err').first()).toContainText('Choose at least one segment.');
    await page.getByTestId('who-segments').click();
    await expect(page.getByPlaceholder('Search segments by name')).toBeVisible();
    const option = page.locator('.cbox-pop .dd-opt').first();
    const segmentName = (await option.locator('.dd-opt-l').innerText()).trim();
    await option.click();
    await expect(page.locator('.cbox-foot')).toContainText(/^1 of \d+ selected/);
    await page.locator('.cbox-done').click();
    await expect(page.locator('.tag-pill')).toHaveText([segmentName]);
    await expect(page.locator('.cbox-count')).toHaveText('1 selected');
    await expect(eligibility).toContainText(segmentName);

    await page.getByTestId('order-type-pickup').click();
    await page.getByTestId('continue').click();
    await page.getByTestId('valid-from').fill(dmy(malaysianToday()));
    await page.getByTestId('valid-until').fill('31/12/2099');
    await page.getByTestId('continue').click();
    await page.getByTestId('continue').click();
    await page.getByTestId('distribution-catalogue').click();
    await page.getByTestId('continue').click();

    await expect(page.locator('.review-row', { hasText: 'Who Can Use It' })).toContainText(`Segments: ${segmentName}`);
    await expect(page.locator('.review-row', { hasText: 'Order Types and Usable at' })).toContainText('Pickup on Mobile App');
    await page.getByTestId('save-voucher').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+$/);
    await page.getByRole('tab', { name: 'Terms' }).click();
    await expect(page.locator('.review-row', { hasText: 'Who Can Use It' })).toContainText(`Segments: ${segmentName}`);
});

test("Eligible Items and Outlets are v1.1's pickers over what the orders carry: an item under its category, and All Outlets or Choose Outlets, at least one; Review and the Voucher page read them back (V5)", async ({ page }) => {
    await open(page, '/vouchers/create');
    await page.getByTestId('voucher-name').fill('Outlet launch RM3 off');
    await page.getByTestId('amount').fill('3');
    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 2 of 6');
    const eligibility = page.getByTestId('summary').getByTestId('summary-step-2');

    // Eligible Items: none is the whole bill; pick one of the items the orders carry.
    await expect(page.getByText('All menu items.')).toBeVisible();
    await page.getByTestId('menu-items').click();
    await expect(page.getByPlaceholder('Search items or categories')).toBeVisible();
    const item = page.locator('.cbox-pop .dd-opt').first();
    const itemName = (await item.locator('.dd-opt-l').innerText()).trim();
    await item.click();
    await expect(page.locator('.cbox-foot')).toContainText(/^1 of \d+ selected/);
    await page.locator('.cbox-done').click();
    await expect(page.locator('.tag-pill')).toHaveText([itemName]);
    await expect(page.getByText("It comes off these items' lines only.")).toBeVisible();
    await expect(page.getByTestId('wallet-preview').getByTestId('wallet-offer')).toContainText(`off ${itemName}`);

    // Outlets: All Outlets, or Choose Outlets with at least one.
    const mode = page.getByTestId('outlet-mode');
    await expect(mode.getByRole('button')).toHaveText(['All Outlets', 'Choose Outlets']);
    await expect(eligibility).toContainText('All outlets');
    await mode.getByRole('button', { name: 'Choose Outlets' }).click();
    const picker = page.getByTestId('outlets');
    await expect(picker).toHaveText('No outlets selected');
    // v1.1's `.outlet-pill`: as wide as its words, at least 290px, not the field's width.
    expect((await picker.boundingBox())!.width).toBeGreaterThanOrEqual(290);
    expect((await picker.boundingBox())!.width).toBeLessThan(400);
    await expect(eligibility).toContainText('No outlets chosen');
    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 2 of 6');
    await expect(page.locator('.fld-err').first()).toContainText('Choose at least one outlet, or switch to All outlets.');

    await picker.click();
    await expect(page.getByPlaceholder('Search for outlet')).toBeVisible();
    // v1.1's `.fx-dimp`: 380px.
    expect(Math.round((await page.getByTestId('outlets-pop').boundingBox())!.width)).toBe(380);
    const outlet = page.locator('.outlet-pick .filter-dim-list .filter-chkrow').first();
    const outletName = (await outlet.innerText()).trim();
    await outlet.click();
    await expect(page.getByTestId('outlets-count')).toHaveText(/^1 of \d+ selected$/);
    const total = Number((await page.getByTestId('outlets-count').innerText()).match(/of (\d+)/)![1]);
    await page.getByRole('button', { name: 'Done' }).click();
    await expect(picker).toHaveText(total === 1 ? `All outlets (1)` : `1 of ${total} outlets selected`);
    await page.getByTestId('order-type-pickup').click();
    await expect(page.locator('.fld-err')).toHaveCount(0);
    await expect(eligibility).toContainText(`1 of ${total} outlets, Pickup`);

    await page.getByTestId('continue').click();
    await page.getByTestId('valid-from').fill(dmy(malaysianToday()));
    await page.getByTestId('valid-until').fill('31/12/2099');
    await page.getByTestId('continue').click();
    await page.getByTestId('continue').click();
    await page.getByTestId('distribution-catalogue').click();
    await page.getByTestId('continue').click();

    // Review's rows and the Terms tab's, by their key alone (`.review-k` in the builder, `dt` on the Voucher page).
    const row = (key: string) => page.locator('.review-row').filter({ has: page.locator(':is(.review-k, dt)', { hasText: new RegExp(`^${key}$`) }) });
    await expect(row('Outlets')).toContainText(outletName);
    await expect(row('Voucher Details')).toContainText(`off ${itemName}`);
    await page.getByTestId('save-voucher').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+$/);
    await page.getByRole('tab', { name: 'Terms' }).click();
    await expect(row('Outlets')).toContainText(outletName);
    await expect(row('Items')).toContainText(itemName);
});

test('on a phone, the Outlets picker and its popover stay inside the page (V5)', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await open(page, '/vouchers/create');
    await page.getByTestId('voucher-name').fill('Phone outlets');
    await page.getByTestId('amount').fill('3');
    await page.getByTestId('continue').click();
    await page.getByTestId('outlet-mode').getByRole('button', { name: 'Choose Outlets' }).click();
    await page.getByTestId('outlets').click();

    for (const box of [await page.getByTestId('outlets').boundingBox(), await page.getByTestId('outlets-pop').boundingBox()]) {
        expect(box!.x).toBeGreaterThanOrEqual(0);
        expect(box!.x + box!.width).toBeLessThanOrEqual(390);
    }
});

test("the builder keeps a stored Voucher's terms it no longer offers: 45 days from issue, a Bonus Points Minimum Spend, and Copies per Member (V1, V8)", async ({ page }) => {
    const ids = seeded();
    await open(page, `/vouchers/${ids.voucher45Days}/edit`);
    await page.getByTestId('step-3').click();
    await expect(page.getByText('Counted from the day a member gets it, or fixed dates.', { exact: true })).toBeVisible();
    await expect(page.getByTestId('valid-for').getByRole('button', { name: '45 Days' })).toHaveAttribute('aria-pressed', 'true');
    await page.getByTestId('step-4').click();
    await expect(page.getByTestId('cap-per-member')).toHaveCount(0);

    await open(page, `/vouchers/${ids.voucherBonusMinSpend}/edit`);
    await page.getByTestId('step-4').click();
    await expect(page.getByTestId('min-spend')).toHaveValue('30.00');
    await expect(page.getByTestId('cap-per-member')).toHaveValue('2');
});

test('the Limits step sets uses per member in a period, a daily cap per outlet and stacking, and Review and the Voucher page read them back (HITL 31)', async ({ page }) => {
    const today = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kuala_Lumpur' });
    await open(page, '/vouchers/create');
    await page.getByTestId('voucher-name').fill('Weekly RM2 off');
    await page.getByTestId('amount').fill('2');
    await page.getByTestId('continue').click();
    await page.getByTestId('order-type-pickup').click();
    await page.getByTestId('continue').click();
    await page.getByTestId('valid-from').fill(dmy(today));
    await page.getByTestId('valid-until').fill('31/12/2099');
    // Set Days and Times starts on v1.1's Mon–Fri, 2pm–5pm.
    await page.getByTestId('when').getByRole('button', { name: 'Set Days and Times' }).click();

    for (const day of [3, 4, 5]) {
        await page.getByTestId(`days-${day}`).click();
    }

    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 4 of 6');
    await expect(page.getByRole('heading', { name: 'Minimum Spend and Uses' })).toBeVisible();

    // Unlimited uses and no total cap, as a new Voucher starts: the prototype's warning.
    await expect(page.getByTestId('unbounded-notice')).toBeVisible();
    await expect(page.getByTestId('uses-period')).toHaveCount(0);
    await page.getByTestId('uses-per-member-2').click();
    await expect(page.getByTestId('unbounded-notice')).toHaveCount(0);
    await page.getByTestId('uses-period').click();
    await page.getByTestId('uses-period-week').click();
    await page.getByTestId('daily-cap-per-outlet').fill('30');
    await page.locator('.switch-card', { hasText: 'Stackable' }).click();
    await expect(page.getByTestId('voucher-stackable')).toBeChecked();
    await page.getByTestId('continue').click();
    await page.getByTestId('distribution-catalogue').click();
    await page.getByTestId('continue').click();

    await expect(page.getByTestId('review')).toContainText('2 per week, Total cap: No limit, Daily outlet cap: 30, Stackable');
    // The days read as written everywhere else, capitalised.
    await expect(page.locator('.review-row', { hasText: 'Schedule' })).toContainText(/31 Dec 2099, .*Mon, Tue, 2pm–5pm$/);
    await page.getByTestId('save-voucher').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+$/);

    await page.getByRole('tab', { name: 'Terms' }).click();
    await expect(page.locator('.review-row', { hasText: 'Uses per Member' })).toContainText('2 per week');
    await expect(page.locator('.review-row', { hasText: 'Stackable' })).toContainText('Can be used with other vouchers');
    await expect(page.locator('.review-row', { hasText: 'Daily Cap per Outlet' })).toContainText('30 uses');
    await expect(page.locator('.review-row', { hasText: 'Total Cap' })).toContainText('No limit');
});

test('When It Can Be Used takes up to three times a day (Add Time), each removable, none overlapping, and Not on Public Holidays; Review, the Summary, the Wallet Preview and the Voucher page read them back (V4)', async ({ page }) => {
    await open(page, '/vouchers/create');
    const name = `Lunch and dinner RM4 off ${Date.now()}`;
    await page.getByTestId('voucher-name').fill(name);
    await page.getByTestId('amount').fill('4');
    await page.getByTestId('continue').click();
    await page.getByTestId('order-type-pickup').click();
    await page.getByTestId('continue').click();
    await page.getByTestId('valid-from').fill(dmy(malaysianToday()));
    await page.getByTestId('valid-until').fill('31/12/2099');

    // Any Time: no days or times, and Not on Public Holidays still there, as v1.1's sits outside them.
    await expect(page.getByTestId('days')).toHaveCount(0);
    await expect(page.getByTestId('not-on-public-holidays')).toBeVisible();

    // Set Days and Times starts on Mon–Fri, 2pm–5pm, with no Remove for the one time.
    await page.getByTestId('when').getByRole('button', { name: 'Set Days and Times' }).click();

    for (const day of [1, 2, 3, 4, 5]) {
        await expect(page.getByTestId(`days-${day}`)).toHaveAttribute('aria-pressed', 'true');
    }

    await expect(page.getByTestId('days-6')).toHaveAttribute('aria-pressed', 'false');
    await expect(page.getByTestId('time-0-from')).toContainText('2pm');
    await expect(page.getByTestId('time-0-until')).toContainText('5pm');
    await expect(page.getByTestId('time-0-remove')).toHaveCount(0);

    // Add Time starts an hour after the last ends and lasts two hours; at three times it goes.
    await page.getByTestId('add-time').click();
    await expect(page.getByTestId('time-1-from')).toContainText('6pm');
    await expect(page.getByTestId('time-1-until')).toContainText('8pm');
    await page.getByTestId('add-time').click();
    await expect(page.getByTestId('time-2-from')).toContainText('9pm');
    await expect(page.getByTestId('time-2-until')).toContainText('11pm');
    await expect(page.getByTestId('add-time')).toHaveCount(0);

    // v1.1's layout: From and Until side by side, 176px each, with Remove below them; on a phone, Until under From and
    // Remove beside it.
    const box = async (testId: string) => (await page.getByTestId(testId).boundingBox())!;
    let [from, until, remove] = [await box('time-1-from'), await box('time-1-until'), await box('time-1-remove')];
    expect(Math.round(from.width)).toBe(176);
    expect(Math.round(until.y)).toBe(Math.round(from.y));
    expect(remove.y).toBeGreaterThanOrEqual(from.y + from.height);
    await page.setViewportSize({ width: 390, height: 844 });
    [from, until, remove] = [await box('time-1-from'), await box('time-1-until'), await box('time-1-remove')];
    expect(until.y).toBeGreaterThanOrEqual(from.y + from.height);
    expect(remove.y).toBeLessThan(until.y + until.height);
    expect(remove.x).toBeGreaterThan(until.x + until.width);
    await page.setViewportSize({ width: 1440, height: 900 });

    await page.getByTestId('time-2-remove').click();
    await expect(page.getByTestId('time-2')).toHaveCount(0);
    await expect(page.getByTestId('add-time')).toBeVisible();

    // A time that overlaps another stops Continue, in v1.1's words, and the Wallet Preview leaves the times out.
    await page.getByTestId('time-1-from').click();
    await page.getByTestId('time-1-from-16:00').click();
    await page.getByTestId('continue').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 3 of 6');
    await expect(page.getByText("End time must be after start time, and times can't overlap.")).toBeVisible();
    await expect(page.getByTestId('wallet-terms')).toHaveText('Valid until 31 Dec 2099');

    // Save as Draft keeps them as they are, as v1.1's; the Draft page marks the Schedule as still to set, and its Step
    // 3 brings them back with the error.
    await page.getByTestId('save-draft').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+\/edit$/);
    const draftId = page.url().match(/\/vouchers\/(\d+)\/edit/)![1];
    await open(page, `/vouchers/${draftId}`);
    await expect(page.getByTestId('voucher-stage')).toHaveText('Draft');
    await expect(page.getByTestId('draft-fix-3')).toContainText('Not set');
    await page.getByTestId('draft-fix-3').first().click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 3 of 6');
    await expect(page.getByTestId('time-1-from')).toContainText('4pm');
    await expect(page.getByText("End time must be after start time, and times can't overlap.")).toBeVisible();

    // No day chosen: the Summary reads the times alone, and the Wallet Preview leaves them out (v1.1).
    for (const day of [1, 2, 3, 4, 5]) {
        await page.getByTestId(`days-${day}`).click();
    }

    await expect(page.getByText('Choose at least one day.')).toBeVisible();
    await expect(page.getByTestId('summary')).not.toContainText('Every day');
    await expect(page.getByTestId('wallet-terms')).toHaveText('Valid until 31 Dec 2099');

    for (const day of [1, 2, 3, 4, 5]) {
        await page.getByTestId(`days-${day}`).click();
    }

    // The Until list ends on midnight.
    await page.getByTestId('time-1-from').click();
    await page.getByTestId('time-1-from-18:00').click();
    await page.getByTestId('time-1-until').click();
    await page.getByTestId('time-1-until-24:00').click();
    await expect(page.getByTestId('time-1-until')).toContainText('midnight');
    await expect(page.getByText("End time must be after start time, and times can't overlap.")).toHaveCount(0);
    await page.getByTestId('not-on-public-holidays').check();

    const when = 'Mon–Fri, 2pm–5pm and 6pm–midnight';
    await expect(page.getByTestId('summary')).toContainText(`${when}, not on public holidays`);
    // The Wallet Preview names the days and times, not the holidays, as v1.1's.
    await expect(page.getByTestId('wallet-terms')).toHaveText(`Valid until 31 Dec 2099, ${when}`);

    await page.getByTestId('continue').click();
    await page.getByTestId('continue').click();
    await page.getByTestId('distribution-catalogue').click();
    await page.getByTestId('continue').click();
    await expect(page.locator('.review-row', { hasText: 'Schedule' })).toContainText(`${when}, not on public holidays`);
    await page.getByTestId('save-voucher').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+$/);
    const id = page.url().match(/\/vouchers\/(\d+)$/)![1];

    await page.getByRole('tab', { name: 'Terms' }).click();
    await expect(page.locator('.review-row', { hasText: 'When' })).toContainText(`${when}, not on public holidays`);

    // Edit Terms reads the stored times back.
    await open(page, `/vouchers/${id}/edit`);
    await page.getByTestId('step-3').click();
    await expect(page.getByTestId('time-1-until')).toContainText('midnight');
    await expect(page.getByTestId('not-on-public-holidays')).toBeChecked();
});

test("the builder's Summary counts the steps set, dots each one and opens it; Estimated Cost prices an amount off, with and without a total cap, and a capped percentage; an uncapped one depends on the order (F8, HITL 106)", async ({ page }) => {
    const today = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kuala_Lumpur' });
    await open(page, '/vouchers/create');

    const summary = page.getByTestId('summary');
    const progress = summary.getByTestId('summary-progress');
    const [offer, eligibility, schedule, limits, distribution] = [1, 2, 3, 4, 5].map((n) => summary.getByTestId(`summary-step-${n}`));
    const cost = page.getByTestId('estimated-cost');

    // Limits' defaults are already complete, as v1.1's are; Offer is the open step, the others untouched.
    await expect(progress).toHaveText('1 of 5 set');
    await expect(offer).toHaveAttribute('data-dot', 'on');
    await expect(offer).toHaveAttribute('aria-current', 'step');
    await expect(offer).toContainText('Not set');
    await expect(eligibility).not.toHaveAttribute('data-dot');
    await expect(eligibility).toContainText('Not set');
    await expect(schedule).not.toHaveAttribute('data-dot');
    await expect(distribution).not.toHaveAttribute('data-dot');
    await expect(limits).toHaveAttribute('data-dot', 'done');
    await expect(limits).toContainText('Unlimited uses');
    await expect(limits).toContainText('Default limit');
    await expect(cost).toHaveCount(0);

    await page.getByTestId('voucher-name').fill('Rail RM3 off');
    await page.getByTestId('amount').fill('3');
    await expect(progress).toHaveText('2 of 5 set');
    await expect(offer).toHaveAttribute('data-dot', 'done');
    await expect(offer).toContainText(/RM\s?3\.00 off/);
    await expect(cost.getByTestId('cost-per-use')).toContainText(/RM\s?3\.00/);
    await expect(cost.getByTestId('cost-per-use')).toContainText(/RM\s?3\.00 off$/);
    await expect(cost.getByTestId('cost-max-total')).toContainText('—');
    await expect(cost.getByTestId('cost-max-total')).toContainText('Set a total cap');

    // A row opens its step; Schedule, visited and left without its dates, turns amber.
    await schedule.click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 3 of 6');
    await expect(schedule).toHaveAttribute('data-dot', 'on');
    await limits.click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 4 of 6');
    await expect(limits).toHaveAttribute('aria-current', 'step');
    await expect(schedule).toHaveAttribute('data-dot', 'miss');
    await expect(limits).toContainText('No cap');

    // Limits in plain words; the total cap gives Max Total.
    await page.getByTestId('uses-per-member-1').click();
    await page.getByTestId('cap-total').fill('500');
    await page.getByTestId('daily-cap-per-outlet').fill('30');
    await page.locator('.switch-card', { hasText: 'Stackable' }).click();
    await expect(limits).toContainText('1 use per member');
    await expect(limits).toContainText('Cap 500, 30/day, Stackable');
    await expect(cost.getByTestId('cost-max-total')).toContainText(/RM\s?1,500/);
    await expect(cost.getByTestId('cost-max-total')).toContainText('500 vouchers, the total cap');

    await schedule.click();
    await page.getByTestId('valid-from').fill(dmy(today));
    await page.getByTestId('valid-until').fill('31/12/2099');
    await expect(progress).toHaveText('3 of 5 set');

    // Eligibility, once seen with an order type ticked, is set (all Members); Distribution once Save to Catalogue is
    // chosen.
    await eligibility.click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 2 of 6');
    await page.getByTestId('order-type-dine_in').click();
    await expect(eligibility).toContainText('All members');
    await expect(eligibility).toContainText('All outlets, Dine-in');
    await distribution.click();
    await page.getByTestId('distribution-catalogue').click();
    await expect(distribution).toContainText('Save to catalogue');
    await expect(progress).toHaveText('All 5 set');
    await expect(progress).toHaveClass(/\bdone\b/);
    await expect(schedule).toContainText('31 Dec 2099');
    await expect(schedule).toContainText('Any time');

    // A percentage off with no cap costs what the order makes it (HITL 106): no figure and no Max Total, until it has a
    // cap, then it costs at most that.
    await offer.click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 1 of 6');
    await page.getByTestId('kind-percent').click();
    await expect(page.getByTestId('kind-percent')).toHaveClass(/\bon\b/);
    await expect(page.locator('label[for="percent"]')).toHaveText('Discount');
    await expect(page.locator('label[for="max_discount"]')).toContainText('Maximum Discount per Order');
    await expect(page.getByTestId('max-discount')).toHaveAttribute('placeholder', 'No maximum');
    // v1.1's warning at 40% or more with no maximum.
    await page.getByTestId('percent').fill('40');
    await expect(page.getByTestId('uncapped-notice')).toHaveText('At 40% or more with no maximum, a large group order has no ceiling on the discount.');
    await page.getByTestId('percent').fill('20');
    await expect(page.getByTestId('uncapped-notice')).toHaveCount(0);
    await expect(offer).toContainText('20% off');
    await expect(cost.getByTestId('cost-per-use')).toContainText('Depends on the order');
    await expect(cost.getByTestId('cost-per-use')).toContainText('20% off with no cap: set the most it takes off to price it.');
    await expect(cost.getByTestId('cost-max-total')).toHaveCount(0);
    await page.getByTestId('max-discount').fill('10');
    await expect(cost.getByTestId('cost-per-use')).toContainText(/RM\s?10\.00/);
    await expect(cost.getByTestId('cost-per-use')).toContainText(/20% off, capped at RM\s?10\.00/);
    await expect(cost.getByTestId('cost-max-total')).toContainText(/RM\s?5,000/);
});

test("Estimated Cost prices a Cash Voucher at its value; Edit Terms keeps the Summary rail until the Voucher is issued, then shows only its Locked Rules (F8, HITL 106)", async ({ page }) => {
    const summary = page.getByTestId('summary');
    const progress = summary.getByTestId('summary-progress');
    const cost = page.getByTestId('estimated-cost');
    const head = page.locator('.record-head .page-head-acts');

    // A Cash Voucher costs its value each use; its total cap gives Max Total.
    await open(page, '/vouchers/create');
    await page.getByTestId('kind-cash').click();
    await page.getByTestId('voucher-name').fill('Rail RM10 cash');
    await page.getByTestId('amount').fill('10');
    await expect(cost.getByTestId('cost-per-use')).toContainText(/RM\s?10\.00/);
    await expect(cost.getByTestId('cost-per-use')).toContainText(/RM\s?10\.00 cash value$/);
    await expect(cost.getByTestId('cost-max-total')).toContainText('—');
    await expect(cost.getByTestId('cost-max-total')).toContainText('Set a total cap');
    await summary.getByTestId('summary-step-4').click();
    await expect(page.getByTestId('step-meta')).toHaveText('Step 4 of 6');
    await page.getByTestId('cap-total').fill('200');
    await expect(cost.getByTestId('cost-max-total')).toContainText(/RM\s?2,000/);
    await expect(cost.getByTestId('cost-max-total')).toContainText('200 vouchers, the total cap');

    // The Ready Voucher, never issued: Edit Terms has the Summary rail with every step set, and its cost, RM8 off with no
    // total cap.
    await open(page, `/vouchers/${seeded().voucherReady}`);
    await head.getByTestId('voucher-more').click();
    await page.getByTestId('edit-voucher').click();
    await expect(page).toHaveURL(new RegExp(`/vouchers/${seeded().voucherReady}/edit$`));
    await expect(progress).toHaveText('All 5 set');
    await expect(summary.getByTestId('summary-step-1')).toContainText(/RM\s?8\.00 off/);
    await expect(cost.getByTestId('cost-per-use')).toContainText(/RM\s?8\.00 off$/);
    await expect(cost.getByTestId('cost-max-total')).toContainText('Set a total cap');
    await expect(page.getByTestId('locked-notice')).toHaveCount(0);
    await expect(page.getByRole('heading', { name: 'Locked Rules' })).toHaveCount(0);

    // An issued Voucher: its rules are fixed, so Locked Rules stand in for the rail, with no Estimated Cost.
    await open(page, `/vouchers/${seeded().voucher}`);
    await head.getByTestId('voucher-more').click();
    await page.getByTestId('edit-voucher').click();
    await expect(page).toHaveURL(new RegExp(`/vouchers/${seeded().voucher}/edit$`));
    await expect(page.getByTestId('locked-notice')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Locked Rules' })).toBeVisible();
    await expect(summary).toContainText('Fixed once issued');
    await expect(progress).toHaveCount(0);
    await expect(summary.getByTestId('summary-step-1')).toHaveCount(0);
    await expect(cost).toHaveCount(0);
    await expect(page.getByTestId('wallet-preview')).toBeVisible();
});

test('a Bonus points Voucher takes a multiplier, from presets or Custom in halves (HITL 27)', async ({ page }) => {
    const today = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kuala_Lumpur' });
    await open(page, '/vouchers/create');
    await page.getByTestId('voucher-name').fill('Double points');

    await page.getByTestId('kind-bonus_points').click();
    await expect(page.getByTestId('points-multiplier-2')).toHaveAttribute('aria-pressed', 'true');
    await expect(page.getByTestId('points-multiplier-unlimited')).toHaveCount(0);
    await expect(page.getByTestId('summary')).toContainText('×2 points on the order');
    // Bonus points cost what the order earns (HITL 106).
    await expect(page.getByTestId('cost-per-use')).toContainText('Depends on the order');
    await expect(page.getByTestId('cost-max-total')).toHaveCount(0);
    await page.getByTestId('points-multiplier-custom').click();
    await page.getByTestId('points-multiplier-number').fill('1.2');
    await page.getByTestId('continue').click();
    await expect(page.getByText('Enter a multiplier from 1.5x to 10x, in halves.')).toBeVisible();
    await page.getByTestId('points-multiplier-number').fill('2.5');
    // Applies To is the Offer step's, as v1.1's: none is the order; an item no order carries yet is added as typed.
    await expect(page.getByText('Applies To', { exact: true })).toBeVisible();
    await expect(page.getByText('All menu items.')).toBeVisible();
    await page.getByTestId('bonus-items').click();
    await page.getByPlaceholder('Search items or categories').fill('ITM-LAUNCH');
    await page.getByTestId('bonus-items-new').click();
    await page.locator('.cbox-done').click();
    await expect(page.getByTestId('bonus-items-tag-ITM-LAUNCH')).toBeVisible();
    await expect(page.getByTestId('summary')).toContainText('×2.5 points on ITM-LAUNCH');
    await page.getByTestId('continue').click();
    // Eligible Items is not asked again for Bonus Points: Applies To names its items.
    await expect(page.getByTestId('step-meta')).toHaveText('Step 2 of 6');
    await expect(page.getByTestId('menu-items')).toHaveCount(0);
    await page.getByTestId('order-type-dine_in').click();
    await page.getByTestId('continue').click();
    await page.getByTestId('valid-from').fill(dmy(today));
    await page.getByTestId('valid-until').fill('31/12/2099');
    await page.getByTestId('continue').click();
    // Not money off, so v1.1's section is Uses alone: a new Bonus Points Voucher has no Minimum Spend.
    await expect(page.getByRole('heading', { name: 'Uses', exact: true })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Minimum Spend and Uses' })).toHaveCount(0);
    await expect(page.getByTestId('min-spend')).toHaveCount(0);
    // Stackable as any Voucher (HITL 88): it stays held beside a stackable discount.
    await page.locator('.switch-card', { hasText: 'Stackable' }).click();
    await page.getByTestId('continue').click();
    await page.getByTestId('distribution-catalogue').click();
    await page.getByTestId('continue').click();

    await expect(page.getByTestId('review')).toContainText('×2.5 points on ITM-LAUNCH');
    await page.getByTestId('save-voucher').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+$/);
    await expect(page.getByTestId('voucher-offer')).toContainText('×2.5 points on ITM-LAUNCH');
    await page.getByRole('tab', { name: 'Terms' }).click();
    await expect(page.locator('.review-row', { hasText: 'Stackable' })).toContainText('Can be used with other vouchers');

    // A created Voucher can be tested before launch (HITL 105).
    await page.getByTestId('send-test').click();
    await expect(page.getByTestId('send-test-form')).toBeVisible();
    await expect(page.getByTestId('send-test-blocked')).toHaveCount(0);
});

/**
 * The line-level Vouchers (V13b, v1.1 `voucher-builder.html` `benefitForm`, `errList` step 0, `benefitText`): each type
 * is chosen, takes its own fields on the Offer step with v1.1's errors on Continue, asks no Eligible Items and no
 * Minimum Spend, and reads back on Review and the Voucher page. Items are typed as IDs no order carries yet, as the
 * pickers allow, so the words are the same on every page.
 */
test.describe('line-level Vouchers', () => {
    const today = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kuala_Lumpur' });

    /** Picks a single-item deal's item, typed (v1.1's single item picker, its "Use “x”"). */
    async function pickItem(page: Page, testId: string, id: string) {
        await page.getByTestId(testId).click();
        await page.getByPlaceholder('Search items or categories').fill(id);
        await page.getByTestId(`${testId}-new`).click();
        await expect(page.getByTestId(testId)).toContainText(id);
    }

    /** Starts a Voucher of the type, named; its Offer step's Continue with nothing set gives v1.1's errors. */
    async function start(page: Page, kind: string, name: string, errors: string[]) {
        await open(page, '/vouchers/create');
        await page.getByTestId('voucher-name').fill(name);
        await page.getByTestId(`kind-${kind}`).click();
        await expect(page.getByTestId(`kind-${kind}`)).toHaveClass(/\bon\b/);
        await page.getByTestId('continue').click();
        await expect(page.getByTestId('step-meta')).toHaveText('Step 1 of 6');
        await expect(page.locator('.fld-err')).toHaveText(errors);
    }

    /** From Eligibility to Create, then the offer on Review and on the Voucher page, its type and its Terms. */
    async function create(page: Page, kind: string, type: string, offer: RegExp, items: string) {
        await expect(page.getByTestId('wallet-preview').getByTestId('wallet-offer')).toHaveText(offer);
        // The Summary rail's Offer: the offer, then its type.
        await expect(page.getByTestId('summary')).toContainText(new RegExp(`${offer.source.slice(1, -1)}\\s*${type}`));
        await page.getByTestId('continue').click();
        await expect(page.getByTestId('step-meta')).toHaveText('Step 2 of 6');
        // The deal names its own items: no Eligible Items.
        await expect(page.getByTestId('menu-items')).toHaveCount(0);
        await page.getByTestId('order-type-pickup').click();
        await page.getByTestId('continue').click();
        await page.getByTestId('valid-from').fill(dmy(today()));
        await page.getByTestId('valid-until').fill('31/12/2099');
        await page.getByTestId('continue').click();
        // Not money off the bill: no Minimum Spend in Limits.
        await expect(page.getByTestId('step-meta')).toHaveText('Step 4 of 6');
        await expect(page.getByTestId('min-spend')).toHaveCount(0);
        await page.getByTestId('continue').click();
        await page.getByTestId('distribution-catalogue').click();
        await page.getByTestId('continue').click();

        // v1.1's Review: "{type}, {offer}".
        await expect(page.getByTestId('review')).toContainText(new RegExp(`${type}, ${offer.source.slice(1, -1)}`));
        await page.getByTestId('save-voucher').click();
        await expect(page).toHaveURL(/\/vouchers\/\d+$/);
        await expect(page.getByTestId('voucher-offer')).toHaveText(offer);
        await expect(page.locator(`a[href*="/vouchers?type=${kind}"]`).first()).toHaveText(type);
        await page.getByRole('tab', { name: 'Terms' }).click();
        await expect(page.locator('.review-row', { has: page.getByText('Items', { exact: true }) })).toContainText(items);
        await expect(page.locator('.review-row', { has: page.getByText('Minimum Spend', { exact: true }) })).toHaveCount(0);
    }

    test('Buy 1 Free 1: one item, the free one the same', async ({ page }) => {
        await start(page, 'buy_1_free_1', 'Milo B1F1', ['Choose the item to buy.']);
        await pickItem(page, 'deal-item', 'ITM-B1F1');
        await expect(page.getByText('The free one is the same item.')).toBeVisible();
        // Its cost is the item's price on the order: there are no menu prices (HITL 106).
        await expect(page.getByTestId('cost-per-use')).toContainText('Depends on the order');
        await create(page, 'buy_1_free_1', 'Buy 1 Free 1', /^Buy one ITM-B1F1, get one free$/, 'ITM-B1F1');
    });

    test('Buy X Get Y: quantities of an item to buy and an item they get, free or at a discount; a draft keeps At a Discount with no percent', async ({ page }) => {
        await start(page, 'buy_x_get_y', 'Toast with Teh', ['Choose the item to buy.', 'Choose the item they get.']);
        // v1.1's defaults: buy 2, get 1, free.
        await expect(page.getByTestId('buy-qty')).toHaveValue('2');
        await expect(page.getByTestId('get-qty')).toHaveValue('1');
        await expect(page.getByTestId('get-kind').getByRole('button', { name: 'Free' })).toHaveAttribute('aria-pressed', 'true');
        await pickItem(page, 'deal-item', 'ITM-TOAST');
        await pickItem(page, 'get-item', 'ITM-TEH');
        await page.getByTestId('buy-qty').fill('0');
        await page.getByTestId('continue').click();
        await expect(page.locator('.fld-err')).toHaveText(['Enter a quantity of 1 or more.']);
        await page.getByTestId('buy-qty').fill('3');
        await expect(page.getByTestId('wallet-preview').getByTestId('wallet-offer')).toHaveText('Buy 3 × ITM-TOAST, get 1 × ITM-TEH free');

        // At a Discount, its percent emptied: Continue asks for it, and Save as Draft keeps the tab.
        await page.getByTestId('get-kind').getByRole('button', { name: 'At a Discount' }).click();
        await expect(page.getByTestId('get-percent')).toHaveValue('50');
        await page.getByTestId('get-percent').fill('');
        await page.getByTestId('continue').click();
        await expect(page.locator('.fld-err')).toHaveText(['Enter a discount between 1% and 99%.']);
        await page.getByTestId('save-draft').click();
        await expect(page).toHaveURL(/\/vouchers\/\d+\/edit$/);
        await expect(page.getByTestId('get-kind').getByRole('button', { name: 'At a Discount' })).toHaveAttribute('aria-pressed', 'true');
        await expect(page.getByTestId('get-percent')).toHaveValue('');
        await expect(page.getByTestId('deal-item')).toContainText('ITM-TOAST');
        await expect(page.getByTestId('buy-qty')).toHaveValue('3');

        await page.getByTestId('get-percent').fill('30');
        await create(page, 'buy_x_get_y', 'Buy X Get Y', /^Buy 3 × ITM-TOAST, get 1 × ITM-TEH at 30% off$/, 'ITM-TOAST, ITM-TEH');
    });

    test('Free item: the item, with an optional Minimum Subtotal on the Offer step', async ({ page }) => {
        await start(page, 'free_item', 'Free Teh', ['Choose the free item.']);
        await pickItem(page, 'deal-item', 'ITM-FREETEH');
        await expect(page.getByTestId('wallet-preview').getByTestId('wallet-offer')).toHaveText('A free ITM-FREETEH');
        await expect(page.getByText('Before tax and service charge, not counting the free item.')).toBeVisible();
        await page.getByTestId('min-subtotal').fill('30');
        await create(page, 'free_item', 'Free item', /^A free ITM-FREETEH with a subtotal of RM\s?30 or more$/, 'ITM-FREETEH');
    });

    test('Member price: an item at its price for Members', async ({ page }) => {
        await start(page, 'member_price', 'Members Milo', ['Choose an item.', 'Enter a member price above RM 0.']);
        await pickItem(page, 'deal-item', 'ITM-MILO');
        await page.getByTestId('deal-price').fill('4.90');
        await create(page, 'member_price', 'Member price', /^ITM-MILO for RM\s?4\.90$/, 'ITM-MILO');
    });

    test('Free item: the Minimum Subtotal left empty reads as a free item with no subtotal', async ({ page }) => {
        await start(page, 'free_item', 'Free Kopi', ['Choose the free item.']);
        await pickItem(page, 'deal-item', 'ITM-FREEKOPI');
        await expect(page.getByTestId('min-subtotal')).toHaveValue('');
        await create(page, 'free_item', 'Free item', /^A free ITM-FREEKOPI$/, 'ITM-FREEKOPI');
    });

    test('Review lists what a line-level Voucher is missing, and its row goes back to the Offer step', async ({ page }) => {
        await open(page, '/vouchers/create');
        await page.getByTestId('voucher-name').fill('Members Teh');
        await page.getByTestId('kind-member_price').click();
        await pickItem(page, 'deal-item', 'ITM-TEH');
        // The member price is left empty: skipping ahead to Review leaves the Offer step, which is not set.
        await page.getByTestId('step-6').click();
        await expect(page.getByTestId('save-voucher')).toBeDisabled();
        await expect(page.getByTestId('review-ready')).toHaveCount(0);
        await expect(page.getByTestId('step-1')).toHaveClass(/miss/);
        await expect(page.getByTestId('review')).toContainText('Voucher Details');
        await page.getByTestId('review-fix-1').first().click();
        await expect(page.getByTestId('step-meta')).toHaveText('Step 1 of 6');
        await expect(page.locator('.fld-err')).toHaveText(['Enter a member price above RM 0.']);
    });

    test('a stored line-level Voucher reads its deal back in Edit Terms, and a changed price is saved', async ({ page }) => {
        await start(page, 'member_price', 'Edit me Milo', ['Choose an item.', 'Enter a member price above RM 0.']);
        await pickItem(page, 'deal-item', 'ITM-EDITMILO');
        await page.getByTestId('deal-price').fill('4.90');
        await create(page, 'member_price', 'Member price', /^ITM-EDITMILO for RM\s?4\.90$/, 'ITM-EDITMILO');
        const id = page.url().match(/\/vouchers\/(\d+)/)![1];

        await open(page, `/vouchers/${id}/edit`);
        await expect(page.getByTestId('kind-member_price')).toHaveClass(/\bon\b/);
        await expect(page.getByTestId('deal-item')).toContainText('ITM-EDITMILO');
        await expect(page.getByTestId('deal-price')).toHaveValue('4.90');
        await page.getByTestId('deal-price').fill('5.50');
        await page.getByTestId('step-6').click();
        await expect(page.getByTestId('review')).toContainText(/Member price, ITM-EDITMILO for RM\s?5\.50/);
        await page.getByTestId('save-voucher').click();
        // Edit Terms saves back to the Voucher's Terms tab.
        await expect(page).toHaveURL(new RegExp(`/vouchers/${id}\\?tab=terms$`));
        await expect(page.getByTestId('flash-status')).toContainText('Voucher saved.');
        await expect(page.getByTestId('voucher-offer')).toHaveText(/^ITM-EDITMILO for RM\s?5\.50$/);
    });

    test('Stackable repeats a deal on one order: Buy 1 Free 1 warns of its share, a Member price of no total cap, one warning at a time (V14)', async ({ page }) => {
        const stackable = page.locator('.switch-card', { hasText: 'Stackable' });

        await start(page, 'buy_1_free_1', 'Repeat Milo', ['Choose the item to buy.']);
        await pickItem(page, 'deal-item', 'ITM-REPEAT');
        await page.getByTestId('step-4').click();
        await expect(page.getByTestId('step-meta')).toHaveText('Step 4 of 6');
        await expect(stackable).toContainText('Can be used with other vouchers, and more than once, on the same order');
        await expect(page.getByTestId('unbounded-notice')).toBeVisible();
        await expect(page.getByTestId('repeat-share-notice')).toHaveCount(0);

        // Stackable with Unlimited uses: the more specific warning takes the place of v1.1's.
        await stackable.click();
        await expect(page.getByTestId('voucher-stackable')).toBeChecked();
        await expect(page.getByTestId('repeat-share-notice')).toHaveText('Stackable at 50% off its items: a large group order can use it again and again. Set a total cap or fewer uses per member.');
        await expect(page.getByTestId('unbounded-notice')).toHaveCount(0);
        await page.getByTestId('uses-per-member-2').click();
        await expect(page.getByTestId('repeat-share-notice')).toBeVisible();
        // One use per member: it cannot repeat.
        await page.getByTestId('uses-per-member-1').click();
        await expect(page.getByTestId('repeat-share-notice')).toHaveCount(0);
        await expect(page.getByTestId('unbounded-notice')).toHaveCount(0);
        // A total cap bounds it: with uses back to 2, the share notice is gone while a cap is set.
        await page.getByTestId('uses-per-member-2').click();
        await expect(page.getByTestId('repeat-share-notice')).toBeVisible();
        await page.getByTestId('cap-total').fill('500');
        await expect(page.getByTestId('repeat-share-notice')).toHaveCount(0);

        await start(page, 'member_price', 'Repeat Members Milo', ['Choose an item.', 'Enter a member price above RM 0.']);
        await page.getByTestId('step-4').click();
        await stackable.click();
        await expect(page.getByTestId('repeat-cap-notice')).toHaveText('Stackable with no total cap: a large group order can use it again and again.');
        await expect(page.getByTestId('unbounded-notice')).toHaveCount(0);
        await page.getByTestId('cap-total').fill('500');
        await expect(page.getByTestId('repeat-cap-notice')).toHaveCount(0);
    });

    test('Bundle: two items or more for one price', async ({ page }) => {
        await start(page, 'bundle', 'Breakfast set', ['Enter a bundle price above RM 0.', 'Choose at least 2 items for a bundle.']);
        await page.getByTestId('deal-price').fill('12.90');
        await page.getByTestId('bundle-items').click();
        await page.getByPlaceholder('Search items or categories').fill('ITM-NASI');
        await page.getByTestId('bundle-items-new').click();
        await page.locator('.cbox-done').click();
        await page.getByTestId('continue').click();
        await expect(page.locator('.fld-err')).toHaveText(['Choose at least 2 items for a bundle.']);
        await page.getByTestId('bundle-items').click();
        await page.getByPlaceholder('Search items or categories').fill('ITM-KOPI');
        await page.getByTestId('bundle-items-new').click();
        await page.locator('.cbox-done').click();
        await create(page, 'bundle', 'Bundle', /^ITM-NASI \+ ITM-KOPI for RM\s?12\.90$/, 'ITM-NASI, ITM-KOPI');
    });
});

// Both add Test Phones, which every send ticks when Preselected: they run one after the other, so neither's phones are
// ticked in the other's send.
test.describe('Test Phones in Send to Test Members', () => {
    test.describe.configure({ mode: 'default' });

    test('staff list a Member\'s phone as a Test Phone, then Send to Test Members puts the Voucher in its Wallet as a test send', async ({ page }) => {
        // A Member's phone as the profile shows it, listed as a Test Phone in Messaging Setup.
        await open(page, `/members/${seeded().member}`);
        const phone = (await page.getByTestId('member-heading').textContent())!.trim();
        await open(page, '/messaging/test-phones');
        await page.getByTestId('add-test-phone').click();
        await page.getByTestId('test-phone').fill(phone);
        await page.getByTestId('save-test-phone').click();
        await expect(page.getByTestId('test-phones')).toContainText(phone.slice(-4));

        // A second Member's phone, not Preselected in Send Test: the dialog leaves it unticked (HITL 73).
        await open(page, `/members/${seeded().consented}`);
        const spare = (await page.getByTestId('member-heading').textContent())!.trim();
        await open(page, '/messaging/test-phones');
        await page.getByTestId('add-test-phone').click();
        await page.getByTestId('test-phone').fill(spare);
        await page.getByTestId('save-test-phone').click();
        const spareRow = page.locator('[data-test^="test-phone-"]', { hasText: spare.slice(-4) });
        await spareRow.getByTestId('preselect-test-phone').click();
        await expect(spareRow.getByTestId('preselect-test-phone')).toHaveAttribute('aria-checked', 'false');
        const ticks = page.getByTestId('send-test-form').locator('label.chk');

        // An old link to the prototype's test page opens the dialog once, and the URL loses its `test=1`.
        await open(page, `/vouchers/${seeded().testable}?test=1`);
        await expect(page.getByTestId('send-test-form')).toBeVisible();
        await expect(page).toHaveURL(new RegExp(`/vouchers/${seeded().testable}$`));
        await expect(page.getByTestId('send-test-blocked')).toHaveCount(0);
        await expect(ticks.filter({ hasText: phone.slice(-4) }).locator('input')).toBeChecked();
        await expect(ticks.filter({ hasText: spare.slice(-4) }).locator('input')).not.toBeChecked();
        await page.getByTestId('send-test-send').click();
        await expect(page.getByTestId('send-test-form')).toHaveCount(0);

        await page.getByRole('tab', { name: 'Issues' }).click();
        await expect(page.getByTestId('voucher-issues')).toContainText('Test Members only');

        // Before launch (HITL 73, 105): Ready to Issue's Send to Test Members on the Ready Voucher ticks only the
        // Preselected phone and sends; the test does not issue it, so it is still Ready, with its checklist.
        await open(page, `/vouchers/${seeded().voucherReady}`);
        await page.getByTestId('ready-send-test').click();
        await expect(page.getByTestId('send-test-form')).toBeVisible();
        await expect(ticks.filter({ hasText: phone.slice(-4) }).locator('input')).toBeChecked();
        await expect(ticks.filter({ hasText: spare.slice(-4) }).locator('input')).not.toBeChecked();
        await page.getByTestId('send-test-send').click();
        await expect(page.getByTestId('send-test-form')).toHaveCount(0);
        await expect(page.getByTestId('flash-status')).toContainText("Tea Time RM8 Off is in 1 test Member's Wallet.");
        await expect(page.getByTestId('voucher-stage')).toHaveText('Ready');
        await expect(page.getByTestId('ready-check')).toBeVisible();
        await expect(page.getByTestId('voucher-distribution-link')).toHaveCount(0);
    });

    test("Send to Test Members from the Scheduled Voucher's header opens with only the Preselected phones ticked (F7, HITL 73)", async ({ page }) => {
        // Two Members whose phones no other journey lists as Test Phones, and who are not anonymised meanwhile: journeys
        // run in parallel. Named, so their rows are found whatever else is listed.
        const ids = seeded();
        const taken = [ids.member, ids.consented, ids.anonymisable];
        await open(page, '/members');
        const listed = await page.locator('[data-test^="member-"]').evaluateAll((links) => links.map((link) => link.getAttribute('data-test')!.slice('member-'.length)));
        const members = listed.filter((id) => /^[0-9a-f-]{36}$/.test(id) && !taken.includes(id)).slice(0, 2);
        expect(members).toHaveLength(2);

        const testers = [
            { member: members[0], name: 'Scheduled tester', preselected: true },
            { member: members[1], name: 'Scheduled spare', preselected: false },
        ];

        for (const tester of testers) {
            await open(page, `/members/${tester.member}`);
            const phone = (await page.getByTestId('member-heading').textContent())!.trim();
            await open(page, '/messaging/test-phones');
            await page.getByTestId('add-test-phone').click();
            await page.getByTestId('test-phone-name').fill(tester.name);
            await page.getByTestId('test-phone').fill(phone);
            await page.getByTestId('save-test-phone').click();
            const row = page.locator('[data-test^="test-phone-"]', { hasText: tester.name });
            await expect(row).toContainText(phone.slice(-4));

            if (!tester.preselected) {
                await row.getByTestId('preselect-test-phone').click();
                await expect(row.getByTestId('preselect-test-phone')).toHaveAttribute('aria-checked', 'false');
            }
        }

        await open(page, `/vouchers/${ids.voucherScheduled}`);
        await expect(page.getByTestId('voucher-stage')).toHaveText('Scheduled');
        await page.locator('.record-head .page-head-acts').getByTestId('send-test').click();
        const form = page.getByTestId('send-test-form');
        await expect(form).toBeVisible();
        await expect(page.getByTestId('send-test-blocked')).toHaveCount(0);
        const ticks = form.locator('label.chk');
        await expect(ticks.filter({ hasText: 'Scheduled tester' }).locator('input')).toBeChecked();
        await expect(ticks.filter({ hasText: 'Scheduled spare' }).locator('input')).not.toBeChecked();
        await expect(page.getByTestId('send-test-send')).toBeEnabled();

        // Cancelled, nothing is sent: it is still Scheduled.
        await form.getByRole('button', { name: 'Cancel' }).click();
        await expect(form).toHaveCount(0);
        await expect(page.getByTestId('voucher-stage')).toHaveText('Scheduled');
    });
});

test("a paused Voucher's header offers Resume, its Wallet reads Paused, and Send to Test Members asks to resume it first", async ({ page }) => {
    // A Voucher of its own, so no other journey sees it paused: a copy of the Ready one, created, then paused. The
    // page offers Pause only once a Voucher runs, so the pause is posted as the page would post it.
    await open(page, `/vouchers/${seeded().voucherReady}`);
    await page.getByTestId('voucher-more').click();
    await page.getByTestId('copy-voucher').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+\/edit$/);
    const copy = page.url().match(/\/vouchers\/(\d+)\/edit/)![1];
    await createCopy(page, copy);
    const head = page.locator('.record-head .page-head-acts');
    await expect(page.getByTestId('voucher-stage')).toHaveText('Ready');
    const paused = await page.evaluate(async (id) => {
        const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)![1]);
        const response = await fetch(`/vouchers/${id}/pause`, { method: 'POST', headers: { 'X-XSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' } });

        return response.ok;
    }, copy);
    expect(paused).toBe(true);
    await open(page, `/vouchers/${copy}`);

    await expect(page.getByTestId('voucher-stage')).toHaveText('Paused');
    // As v1.1's `primary()`: its main action, Send to Test Members, then Resume in Pause's place.
    await expect(head.locator(':scope > *')).toHaveText(['Edit Terms', 'Send to Test Members', 'Resume', '']);
    await expect(head.getByTestId('pause-voucher')).toHaveCount(0);
    // v1.1's banner on Performance, with its own Resume (VC-11).
    await expect(page.getByTestId('paused-notice')).toContainText('Issuing paused. No new copies are being issued');
    await expect(page.getByTestId('paused-resume')).toBeVisible();

    await head.getByTestId('send-test').click();
    await expect(page.getByTestId('send-test-blocked')).toHaveText('This voucher is paused: resume it to test it.');
    await expect(page.getByTestId('send-test-send')).toBeDisabled();
    await page.getByRole('button', { name: 'Cancel' }).click();

    await page.getByRole('tab', { name: 'Terms' }).click();
    await expect(page.getByTestId('wallet-preview').getByTestId('wallet-cta')).toHaveText('Paused');

    await head.getByTestId('resume-voucher').click();
    await expect(page.getByTestId('voucher-stage')).toHaveText('Ready');
    await expect(head.getByTestId('resume-voucher')).toHaveCount(0);
});

test('All Vouchers\' Ready tab holds a Voucher nothing gives yet; a Voucher\'s Campaigns tab lists what carries it, or says it is in none (HITL 104)', async ({ page }) => {
    const ids = seeded();

    // v1.1's tabs, in its order; Ready holds Tea Time RM8 Off, not Year End RM15 Off, which starts in two weeks.
    await open(page, '/vouchers');
    await expect(page.getByTestId('voucher-tabs').getByRole('tab')).toHaveText([/^All/, /^Running/, /^Scheduled/, /^Paused/, /^Ready/, /^Drafts/, /^Ended/]);
    // Status is shown by default, second (v1.1 `VM.listCols`).
    await expect(page.locator('[data-test="list-table"] thead th').nth(1)).toHaveText(/^Status/);
    await expect(page.locator('tr', { has: page.getByTestId(`voucher-${ids.voucherReady}`) }).locator('td').nth(1)).toHaveText('Ready');
    await page.getByTestId('tab-ready').click();
    await expect(page.getByTestId(`voucher-${ids.voucherReady}`)).toBeVisible();
    await expect(page.getByTestId(`voucher-${ids.voucherScheduled}`)).toHaveCount(0);
    await page.getByTestId('tab-scheduled').click();
    await expect(page.getByTestId(`voucher-${ids.voucherScheduled}`)).toBeVisible();
    await expect(page.getByTestId(`voucher-${ids.voucherReady}`)).toHaveCount(0);

    // The Ready Voucher: nothing carries it, so its Campaigns tab offers to send it; its Type link filters All Vouchers.
    await open(page, `/vouchers/${ids.voucherReady}`);
    await expect(page.getByTestId('voucher-stage')).toHaveText('Ready');
    await expect(page.getByTestId('voucher-runs')).toHaveText('Not started');
    await expect(page.getByTestId('voucher-carrier-link')).toHaveCount(0);
    await page.getByRole('tab', { name: 'Campaigns' }).click();
    await expect(page.getByTestId('no-campaigns')).toContainText('Not in a campaign yet');
    await page.getByTestId('voucher-type-link').click();
    await expect(page).toHaveURL(/\/vouchers\?type=amount$/);
    await expect(page.getByTestId(`voucher-${ids.voucherReady}`)).toBeVisible();

    // Birthday RM10 Off: the Birthday Treat Automation gives it, named in its links and listed in its Campaigns tab.
    await open(page, `/vouchers/${ids.voucherAutomated}`);
    await expect(page.getByTestId('voucher-stage')).toHaveText('Running');
    await expect(page.getByTestId('voucher-carrier-link')).toHaveText('Birthday Treat');
    await expect(page.getByTestId('voucher-runs')).toHaveText(/^\d{1,2} \p{L}+( \d{4})? – ongoing$/u);
    await expect(page.getByTestId('voucher-distribution-link')).toContainText('Automation');
    await page.getByRole('tab', { name: 'Campaigns' }).click();
    const row = page.getByTestId('voucher-campaigns').locator('tbody tr');
    await expect(row).toHaveCount(1);
    await expect(row).toContainText('Birthday Treat');
    await expect(row).toContainText('On');
    await expect(row).toContainText('Automation');
});

test('a Voucher before it starts reads Ready to Issue or Launch Readiness beside its Wallet Preview, and its header leads with what its distribution needs (F6)', async ({ page }) => {
    const ids = seeded();
    const head = page.locator('.record-head .page-head-acts');
    const check = page.getByTestId('ready-check');
    const wallet = page.getByTestId('wallet-preview');

    // Ready: nothing gives it, so it warns it is in no campaign, and both the header and the check lead with Send in Campaign.
    await open(page, `/vouchers/${ids.voucherReady}`);
    await expect(check.locator('h2')).toHaveText('Ready to Issue');
    await expect(check.locator('.panel-desc')).toHaveText('Saved and ready to issue. Performance figures fill in once members redeem it.');
    await expect(check.getByTestId('check-terms')).toContainText('Offer and terms set');
    await expect(check.getByTestId('check-start')).toHaveClass(/psr-warn/);
    await expect(check.getByTestId('check-start')).toContainText('Not attached to a campaign yet');
    await expect(check.getByTestId('check-channels')).toContainText('Mobile App');
    await expect(page.getByTestId('ready-actions').locator('a, button')).toHaveText(['Send in Campaign', 'Send to Test Members']);
    await expect(page.getByTestId('voucher-profile')).toHaveCount(0);
    await expect(head.locator(':scope > *')).toHaveText(['Send in Campaign', 'Send to Test Members', '']);
    await expect(head.getByTestId('pause-voucher')).toHaveCount(0);
    await expect(wallet.getByTestId('wallet-brand')).toContainText('Hungry House');
    await expect(wallet.getByTestId('wallet-title')).toHaveText('Tea Time RM8 Off');
    await expect(wallet.getByTestId('wallet-terms')).toContainText(/min spend RM\s?40$/);
    await expect(wallet.getByTestId('wallet-stage')).toHaveText('Ready');
    await expect(wallet.getByTestId('wallet-cta')).toHaveText('Use');

    // Scheduled: its first day starts it, so Launch Readiness, and still no Pause.
    await open(page, `/vouchers/${ids.voucherScheduled}`);
    await expect(check.locator('h2')).toHaveText('Launch Readiness');
    await expect(check.locator('.panel-desc')).toContainText(/^Starts \d+ \w+ \d{4}\. /);
    await expect(check.getByTestId('check-start')).toHaveClass(/psr-pos/);
    await expect(check.getByTestId('check-start')).toContainText('Launch scheduled');
    await expect(head.getByTestId('send-voucher')).toBeVisible();
    await expect(head.getByTestId('pause-voucher')).toHaveCount(0);

    // Running in a Campaign's way (staff gave it to a Segment): Send in Campaign, then Pause; Performance as before.
    await open(page, `/vouchers/${ids.voucher}`);
    await expect(check).toHaveCount(0);
    await expect(head.getByTestId('send-voucher')).toBeVisible();
    await expect(head.getByTestId('pause-voucher')).toBeVisible();

    // Given only as a Reward in the shop (v1.1's Claim with points): Edit Terms leads, and More no longer repeats it.
    await open(page, '/vouchers');
    const href = await page.getByRole('link', { name: 'RM3 off (seeded reward)' }).first().getAttribute('href');
    await open(page, href!.replace(/\?.*$/, ''));
    await expect(head.getByTestId('edit-terms-primary')).toHaveText('Edit Terms');
    await expect(head.getByTestId('send-voucher')).toHaveCount(0);
    await head.getByTestId('voucher-more').click();
    await expect(page.getByTestId('edit-voucher')).toHaveCount(0);
    await page.keyboard.press('Escape');
});

test("a Voucher's Terms sit beside its Wallet Preview, under it at 960px and narrower (F6)", async ({ page }) => {
    await open(page, `/vouchers/${seeded().voucher}?tab=terms`);
    const terms = page.getByTestId('voucher-terms');
    const distribution = page.getByTestId('voucher-distribution');
    const wallet = page.getByTestId('wallet-preview');
    await expect(page.getByTestId('voucher-terms-split').locator('h3.review-h')).toHaveText('Always On');

    let [t, d, w] = [(await terms.boundingBox())!, (await distribution.boundingBox())!, (await wallet.boundingBox())!];
    expect(w.x, 'the preview at the right of the terms').toBeGreaterThan(t.x + t.width);
    expect(w.width).toBeCloseTo(336, 0);
    expect(w.y).toBeCloseTo(t.y, 0);
    expect(d.y, 'Distribution under Terms').toBeGreaterThan(t.y + t.height);

    await page.setViewportSize({ width: 900, height: 900 });
    [t, d, w] = [(await terms.boundingBox())!, (await distribution.boundingBox())!, (await wallet.boundingBox())!];
    expect(w.x, 'one column: the preview under Distribution').toBeCloseTo(t.x, 0);
    expect(w.width).toBeCloseTo(t.width, 0);
    expect(w.y).toBeGreaterThan(d.y + d.height);
});

/** Creates a duplicated Voucher: a copy has every term but its way to members, so Create needs only Distribution. */
async function createCopy(page: Page, copy: string): Promise<void> {
    await open(page, `/vouchers/${copy}/edit?step=4`);
    await page.getByTestId('distribution-catalogue').click();
    await page.getByTestId('continue').click();
    await page.getByTestId('save-voucher').click();
    await expect(page).toHaveURL(new RegExp(`/vouchers/${copy}$`));
}

test('a duplicated Voucher is a Draft with Distribution left to choose; created, it is Ready, and once ended only Duplicate is left (F6, ADR-041 §3)', async ({ page }) => {
    const ids = seeded();
    await open(page, `/vouchers/${ids.voucherReady}`);
    await page.getByTestId('voucher-more').click();
    await page.getByTestId('copy-voucher').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+\/edit$/);
    const copy = page.url().match(/\/vouchers\/(\d+)\/edit/)![1];

    await expect(page.getByTestId('flash-status')).toContainText('Voucher copied as a draft. Change its terms, then create it.');

    await open(page, `/vouchers/${copy}`);
    const head = page.locator('.record-head .page-head-acts');
    await expect(page.getByTestId('voucher-stage')).toHaveText('Draft');
    await expect(page.getByTestId('draft-caption')).toHaveText(/, 1 required field left$/);
    await expect(page.getByTestId('draft-completed')).toHaveText('4 of 6 steps');
    await expect(head.getByTestId('continue-editing')).toHaveAttribute('href', `/vouchers/${copy}/edit?step=4`);

    await createCopy(page, copy);
    const check = page.getByTestId('ready-check');
    await expect(page.getByTestId('voucher-stage')).toHaveText('Ready');
    await expect(head.getByTestId('activate-voucher')).toHaveCount(0);
    await expect(check.locator('h2')).toHaveText('Ready to Issue');

    page.once('dialog', (dialog) => dialog.accept());
    await page.getByTestId('voucher-more').click();
    await page.getByTestId('end-voucher').click();
    await expect(page.getByTestId('voucher-stage')).toHaveText('Ended');
    await expect(head.locator(':scope > *')).toHaveCount(1);
    await expect(head.getByTestId('copy-voucher')).toHaveText('Duplicate');
    await expect(page.getByTestId('wallet-preview')).toHaveCount(0);
    // It was never sent, and an Ended Voucher can't be: Performance says so, with nothing to send it.
    const notIssued = page.getByTestId('not-issued');
    await expect(notIssued.locator('b')).toHaveText('Never sent');
    await expect(notIssued).toContainText('It ended before any Member was given it. Duplicate it to send the same offer.');
    await expect(notIssued.locator('a, button')).toHaveCount(0);

    // Its Terms: the Wallet's off pill reads Ended, and there is nothing to edit.
    await page.getByRole('tab', { name: 'Terms' }).click();
    await expect(page.getByTestId('wallet-preview').getByTestId('wallet-cta')).toHaveText('Ended');
    await expect(page.getByTestId('voucher-terms').getByTestId('edit-terms')).toHaveCount(0);
    await expect(page.getByTestId('voucher-terms')).toBeVisible();
});

test("on a phone, the Ready Voucher's check stacks above its Wallet Preview, and nothing runs off the page (F6)", async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await open(page, `/vouchers/${seeded().voucherReady}`);
    const check = (await page.getByTestId('ready-check').boundingBox())!;
    const wallet = (await page.getByTestId('wallet-preview').boundingBox())!;

    expect(wallet.y, 'the Wallet Preview under the check').toBeGreaterThanOrEqual(check.y + check.height);
    expect(wallet.x).toBeCloseTo(check.x, 0);
    expect(wallet.width).toBeCloseTo(check.width, 0);
    expect(check.x + check.width).toBeLessThanOrEqual(390);
    expect(await page.evaluate(() => document.documentElement.scrollWidth), 'no sideways scroll').toBeLessThanOrEqual(390);
});

test('a Draft leads with Delete Draft and Continue Editing, and Delete Draft asks first, then removes it (VC-14)', async ({ page }) => {
    // A copy of the Ready Voucher: a Draft nothing issued or names.
    await open(page, `/vouchers/${seeded().voucherReady}`);
    await page.getByTestId('voucher-more').click();
    await page.getByTestId('copy-voucher').click();
    await expect(page).toHaveURL(/\/vouchers\/\d+\/edit$/);
    const copy = page.url().match(/\/vouchers\/(\d+)\/edit/)![1];

    await open(page, `/vouchers/${copy}`);
    const head = page.locator('.record-head .page-head-acts');
    await expect(head.locator(':scope > *')).toHaveText(['Delete Draft', 'Continue Editing']);

    await head.getByTestId('continue-editing').click();
    await expect(page).toHaveURL(new RegExp(`/vouchers/${copy}/edit\\?step=4$`));
    await open(page, `/vouchers/${copy}`);

    // Cancel keeps it; Delete Draft removes it and lands on All Vouchers.
    await head.getByTestId('delete-draft').click();
    const dialog = page.getByTestId('delete-draft-dialog');
    await expect(dialog).toContainText('Delete This Draft?');
    await expect(dialog).toContainText('This cannot be undone.');
    await dialog.getByRole('button', { name: 'Cancel' }).click();
    await expect(dialog).toHaveCount(0);
    await head.getByTestId('delete-draft').click();
    await page.getByTestId('delete-draft-confirm').click();
    await expect(page).toHaveURL(/\/vouchers$/);
    await expect(page.getByTestId('flash-status')).toContainText('deleted.');
    await expect(page.getByTestId(`voucher-${copy}`)).toHaveCount(0);
});

test("a Voucher's Repeat Orders count its users, as v1.1's (W9)", async ({ page }) => {
    // Lunch RM4 Off, used week by week for the last year (the UI seed's voucherUses).
    await open(page, '/vouchers');
    const href = await page.getByRole('link', { name: 'Lunch RM4 Off' }).first().getAttribute('href');
    await open(page, `${href!.replace(/\?.*$/, '')}?period=91`);
    const repeat = page.getByTestId('voucher-repeat');
    await expect(repeat).toContainText('Its users who ordered again with no voucher');
    await expect(repeat.locator('thead th')).toHaveText(['When', 'Users', 'Share']);
});

test("All Vouchers counts in the chosen dates under the period bar, with v1.1's columns, pages of 50 and a search over Type and Distribution (PV-37 to PV-39)", async ({ page }) => {
    await open(page, '/vouchers');
    // The period bar with no Previous Period: nothing here is compared.
    await expect(page.getByTestId('period-picker')).toBeVisible();
    await expect(page.getByTestId('period-picker')).not.toContainText('Previous Period');

    const heads = page.locator('[data-test="list-table"] thead th');
    await expect(heads).toHaveCount(10);
    // A sortable head carries its sort arrow on a line of its own: the label is the first line.
    expect((await heads.allInnerTexts()).map((text) => text.split('\n')[0].trim())).toEqual(['Voucher', 'Status', 'Type', 'Given Through', 'Segments', 'Issuing From', 'Valid For', 'Issued', 'Used', 'Use Rate']);

    // Every row on one page of 50 at most, its range under the table.
    const rows = page.locator('[data-test="list-table"] tbody tr');
    const total = await rows.count();
    expect(total).toBeGreaterThan(0);
    expect(total).toBeLessThanOrEqual(50);
    await expect(page.getByTestId('list-range')).toHaveText(new RegExp(`^1–${total} of \\d+$`));

    // The search reads a Voucher's Type as well as its name.
    const type = (await rows.first().locator('td').nth(2).innerText()).trim();
    await page.locator('[data-test="list-search"]').first().fill(type);
    await expect(rows.first()).toBeVisible();
    await expect(rows.first().locator('td').nth(2)).toHaveText(type);

    // Edit Columns offers v1.1's other figures, under its sections.
    await page.getByTestId('edit-columns').click();

    for (const key of ['points', 'tiers', 'to', 'when', 'discount', 'sales', 'roi', 'outstanding', 'spent', 'users', 'new', 'wonBack', 'regular', 'back30', 'back60']) {
        await expect(page.getByTestId(`column-pick-${key}`)).toHaveCount(1);
    }
});

test("a Voucher's Breakdown has no line under its title, and By Outlet says it lists the top 12 (PV-41)", async ({ page }) => {
    // Lunch RM4 Off, used week by week for the last year (the UI seed's voucherUses).
    await open(page, '/vouchers');
    const href = await page.getByRole('link', { name: 'Lunch RM4 Off' }).first().getAttribute('href');
    await open(page, `${href!.replace(/\?.*$/, '')}?period=91`);
    const breakdown = page.getByTestId('voucher-breakdown');
    await expect(breakdown).not.toContainText('Uses in the chosen dates, by order channel or outlet');
    await expect(breakdown.getByTestId('breakdown-top')).toHaveCount(0);

    await breakdown.getByRole('button', { name: 'By Outlet' }).click();
    await expect(breakdown.getByTestId('breakdown-top')).toHaveText('Top 12 outlets by uses.');
});

test('Voucher Settings reads as view sections: a switch saves at once with an Undo, and Cap Alerts saves from its dialog with an Undo (PV-42)', async ({ page }) => {
    await open(page, '/vouchers/settings');
    const promotions = page.getByTestId('with-promotions');
    const was = await promotions.getAttribute('aria-checked');

    await promotions.click();
    await expect(promotions).not.toHaveAttribute('aria-checked', was!);
    await page.locator('[data-sonner-toast]').filter({ hasText: 'Discount vouchers with promotions turned' }).getByRole('button', { name: 'Undo' }).click();
    await expect(promotions).toHaveAttribute('aria-checked', was!);

    const emails = page.getByTestId('alert-emails');
    const before = (await emails.innerText()).trim();
    await page.getByTestId('edit-cap-alerts').click();
    await page.getByTestId('cap-alerts-form').getByTestId('alert-email-0').fill('cap-check@example.test');
    await page.getByTestId('save-cap-alerts').click();
    await expect(page.getByTestId('cap-alerts-form')).toHaveCount(0);
    await expect(emails).toContainText('cap-check@example.test');

    await page.locator('[data-sonner-toast]').filter({ hasText: 'Cap alert emails saved' }).getByRole('button', { name: 'Undo' }).click();
    await expect(emails).toHaveText(before);
});
