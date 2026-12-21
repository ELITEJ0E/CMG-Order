import { expect, open, test } from '../../fixtures';

/**
 * Segment journeys (CDP v1.1 gaps W7): a Segment on the Usual daypart is built, saved and read back as chips; then
 * archived and restored from its page's ⋯ menu, beside Duplicate. They change the data, so they run after every
 * read-only spec (the journeys project).
 */
test('staff build a Segment on the Usual daypart, archive it from its page and restore it there', async ({ page }) => {
    const name = `Not at breakfast ${Date.now()}`;

    await open(page, '/segments/create');
    await page.getByTestId('segment-name').fill(name);
    await page.getByTestId('condition-fact').click();
    await page.getByTestId('condition-fact-main_day_part').click();
    await page.getByTestId('condition-operator').click();
    await page.getByTestId('condition-operator-not_in').click();
    await page.getByTestId('condition-options').click();
    await page.getByTestId('condition-options-breakfast').click();
    await page.keyboard.press('Escape');
    await expect(page.getByTestId('summary-rule')).toHaveText('Usual daypart is not Breakfast');
    await expect(page.getByTestId('preview-count')).not.toHaveText('');
    // v1.1's Summary: Members, Can Be Messaged, Cannot Be Messaged and Average Lifetime Spend, in whole ringgit.
    await expect(page.getByTestId('preview-average-spend')).toHaveText(/^RM\s[\d,]+$/);

    await page.getByTestId('save-segment').click();
    await expect(page).toHaveURL(/\/segments\/\d+$/);
    // v1.1's toast (builder.html): the name, and how many match the saved rule today.
    await expect(page.getByTestId('flash-status')).toContainText(new RegExp(`Segment ${name} saved; [\\d,]+ members? match(es)? today`));
    await expect(page.getByTestId('rule-line-0')).toHaveText(/Usual daypart\s*is not\s*Breakfast/);
    // Its first run was queued as it was saved; the harness runs queues in the request, so the trend has its first day.
    await expect(page.getByTestId('segment-trend').locator('.trend-tile').first()).toBeVisible();
    await expect(page.getByTestId('segment-trend').getByTestId('trend-empty')).toHaveCount(0);
    const segmentUrl = page.url();

    await page.getByTestId('segment-more').click();
    await expect(page.getByTestId('duplicate-segment')).toBeVisible();
    await expect(page.getByTestId('restore-segment')).toHaveCount(0);
    await page.getByTestId('archive-segment').click();
    await expect(page).toHaveURL(/\/segments\/library$/);
    await expect(page.getByTestId('flash-status')).toContainText('Segment archived.');

    await open(page, segmentUrl);
    await expect(page.getByTestId('segment-status')).toHaveText('Archived');
    await expect(page.getByTestId('archived-notice')).toContainText('Restore it from More actions');
    await page.getByTestId('segment-more').click();
    await expect(page.getByTestId('archive-segment')).toHaveCount(0);
    await page.getByTestId('restore-segment').click();
    await expect(page.getByTestId('flash-status')).toContainText('Segment restored.');
    await expect(page.getByTestId('segment-status')).toHaveText('Not Used');
    await expect(page.getByTestId('archived-notice')).toHaveCount(0);
});

test('staff duplicate a Segment: the copy is not saved until Save, then opens as its own Segment (v1.1 PV-34)', async ({ page }) => {
    const name = `Copied ${Date.now()}`;

    await open(page, '/segments/create');
    await page.getByTestId('segment-name').fill(name);
    await page.getByTestId('condition-fact').click();
    await page.getByTestId('condition-fact-main_day_part').click();
    await page.getByTestId('condition-operator').click();
    await page.getByTestId('condition-operator-in').click();
    await page.getByTestId('condition-options').click();
    await page.getByTestId('condition-options-dinner').click();
    await page.keyboard.press('Escape');
    await page.getByTestId('save-segment').click();
    await expect(page).toHaveURL(/\/segments\/\d+$/);
    const source = page.url();

    await page.getByTestId('segment-more').click();
    await page.getByTestId('duplicate-segment').click();
    await expect(page).toHaveURL(/\/segments\/create\?copy=\d+$/);
    await expect(page.getByTestId('segment-name')).toHaveValue(`Copy of ${name}`);
    await expect(page.getByTestId('summary-rule')).toHaveText('Usual daypart is Evening');

    await page.getByTestId('save-segment').click();
    await expect(page).toHaveURL(/\/segments\/\d+$/);
    expect(page.url()).not.toBe(source);
    await expect(page.getByTestId('page-trail-name')).toHaveText(`Copy of ${name}`);
    await expect(page.getByTestId('rule-line-0')).toHaveText(/Usual daypart\s*is\s*Evening/);
});
