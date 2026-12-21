import type { Page } from '@playwright/test';
import { dmy, expect, malaysianToday, open, test } from '../../fixtures';

/**
 * Leave Without Saving? (CDP prototype v1.1 `shell.js`, F1): an editor holding unsaved work asks before staff leave
 * it, and the tier sheet before it closes; Keep Editing keeps the work, Leave goes. Untouched, it leaves
 * without asking. Nothing is saved here, so no record another journey reads changes.
 */
const dialog = (page: Page) => page.getByTestId('leave-dialog');

test('a new Segment leaves untouched without asking; once changed, leaving asks, Keep Editing keeps the work and Leave goes', async ({ page }) => {
    await open(page, '/segments/create');
    const state = page.getByTestId('save-state');
    await expect(state).toHaveText('Not saved yet');
    await expect(state).toHaveAttribute('data-state', 'clean');
    await page.getByTestId('cancel').click();
    await expect(page).toHaveURL(/\/segments\/library$/);
    await expect(dialog(page)).toHaveCount(0);

    await open(page, '/segments/create');
    await page.getByTestId('segment-name').fill('Leave Without Saving check');
    await expect(state).toHaveText('Unsaved changes');
    await expect(state).toHaveAttribute('data-state', 'dirty');

    // Cancel asks, and Keep Editing stays with the work.
    await page.getByTestId('cancel').click();
    await expect(dialog(page)).toBeVisible();
    await expect(dialog(page)).toContainText('Leave Without Saving?');
    await expect(dialog(page)).toContainText('Your changes on this page will be lost.');
    await page.getByTestId('keep-editing').click();
    await expect(dialog(page)).toHaveCount(0);
    await expect(page).toHaveURL(/\/segments\/create$/);
    await expect(page.getByTestId('segment-name')).toHaveValue('Leave Without Saving check');

    // The sidebar asks too; Escape keeps editing.
    await page.getByRole('link', { name: 'Segment Performance' }).click();
    await expect(dialog(page)).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(dialog(page)).toHaveCount(0);
    await expect(page).toHaveURL(/\/segments\/create$/);

    // Leave goes where staff asked, and nothing was saved.
    await page.getByRole('link', { name: 'Segment Performance' }).click();
    await page.getByTestId('leave-page').click();
    await expect(page).toHaveURL(/\/segments$/);
    await expect(dialog(page)).toHaveCount(0);
});

test("the browser's Back and Forward ask over a changed Segment, and go without asking over an untouched one", async ({ page }) => {
    await open(page, '/segments/library');
    await page.getByTestId('add-segment').first().click();
    await expect(page).toHaveURL(/\/segments\/create$/);
    const name = page.getByTestId('segment-name');

    // Untouched: Cancel, then Back, go at once.
    await page.getByTestId('cancel').click();
    await expect(page).toHaveURL(/\/segments\/library$/);
    await page.goBack();
    await expect(page).toHaveURL(/\/segments\/create$/);
    await expect(dialog(page)).toHaveCount(0);

    // Changed, Forward asks: Keep Editing keeps the page and the work.
    await name.fill('Back and Forward check');
    await page.goForward();
    await expect(dialog(page)).toBeVisible();
    await page.getByTestId('keep-editing').click();
    await expect(dialog(page)).toHaveCount(0);
    await expect(page).toHaveURL(/\/segments\/create$/);
    await expect(name).toHaveValue('Back and Forward check');

    // Back asks too: Keep Editing, then Leave goes back.
    await page.goBack();
    await expect(dialog(page)).toBeVisible();
    await page.getByTestId('keep-editing').click();
    await expect(page).toHaveURL(/\/segments\/create$/);
    await expect(name).toHaveValue('Back and Forward check');
    await page.goBack();
    await expect(dialog(page)).toBeVisible();
    await page.getByTestId('leave-page').click();
    await expect(page).toHaveURL(/\/segments\/library$/);
    await expect(dialog(page)).toHaveCount(0);

    // Forward again: the builder as it was drawn, untouched, and Back leaves it without asking.
    await page.goForward();
    await expect(page).toHaveURL(/\/segments\/create$/);
    await expect(name).not.toHaveValue('Back and Forward check');
    await page.goBack();
    await expect(page).toHaveURL(/\/segments\/library$/);
    await expect(dialog(page)).toHaveCount(0);

    // A Leave is over once the next page is drawn: a change there asks again.
    await page.goForward();
    await name.fill('Asked again');
    await page.goBack();
    await expect(dialog(page)).toBeVisible();
    await page.getByTestId('leave-page').click();
    await expect(page).toHaveURL(/\/segments\/library$/);
});

test("the tier sheet asks before it closes over a changed tier, and Loyalty Rules asks before it is left, a reload in the browser's own words", async ({ page }) => {
    await open(page, '/loyalty/edit/tiers');
    const sheet = page.getByTestId('tier-sheet');
    const tierName = page.getByTestId('tier-sheet-name');

    // Untouched, it closes at once.
    await page.getByTestId('edit-tier-1').click();
    await expect(sheet).toBeVisible();
    const name = await tierName.inputValue();
    await page.getByTestId('tier-sheet-close').click();
    await expect(sheet).toHaveCount(0);
    await expect(dialog(page)).toHaveCount(0);

    // Changed, Close asks: Keep Editing keeps the sheet and the change.
    await page.getByTestId('edit-tier-1').click();
    await tierName.fill(`${name} Plus`);
    await page.getByTestId('tier-sheet-close').click();
    await expect(dialog(page)).toBeVisible();
    await page.getByTestId('keep-editing').click();
    await expect(dialog(page)).toHaveCount(0);
    await expect(sheet).toBeVisible();
    await expect(tierName).toHaveValue(`${name} Plus`);

    // Cancel asks too, and Leave closes it with the ladder as it was: the page has nothing to save.
    await sheet.getByRole('button', { name: 'Cancel' }).click();
    await expect(dialog(page)).toBeVisible();
    await page.getByTestId('leave-page').click();
    await expect(sheet).toHaveCount(0);
    await expect(page.getByTestId('tier-1')).toContainText(name);
    await expect(page.getByTestId('tier-1')).not.toContainText(`${name} Plus`);
    await expect(page.getByTestId('save-state')).toHaveText('No changes');

    // Escape on a changed tier asks as well.
    await page.getByTestId('edit-tier-1').click();
    await tierName.fill(`${name} Plus`);
    await page.keyboard.press('Escape');
    await expect(dialog(page)).toBeVisible();
    await page.getByTestId('leave-page').click();
    await expect(sheet).toHaveCount(0);

    // The page's own change: Cancel asks in the page's words, a reload in the browser's own.
    const startsOn = page.getByTestId('starts-on');
    const today = dmy(malaysianToday());
    const tomorrow = dmy(new Date(Date.now() + 86_400_000).toLocaleDateString('en-CA', { timeZone: 'Asia/Kuala_Lumpur' }));
    await startsOn.fill((await startsOn.inputValue()) === today ? tomorrow : today);
    await expect(page.getByTestId('save-state')).toHaveText('Unsaved changes');
    await page.getByTestId('cancel').click();
    await expect(dialog(page)).toBeVisible();
    await page.getByTestId('keep-editing').click();

    const asked = page.waitForEvent('dialog');
    page.once('dialog', (prompt) => void prompt.accept());
    await page.reload();
    expect((await asked).type()).toBe('beforeunload');

    // Reloaded, nothing is changed: Cancel leaves at once.
    await expect(page.getByTestId('save-state')).toHaveText('No changes');
    await page.getByTestId('cancel').click();
    await expect(page).toHaveURL(/\/loyalty$/);
    await expect(dialog(page)).toHaveCount(0);
});

test('a new WhatsApp template reads Not saved yet, not amber, until it changes', async ({ page }) => {
    await open(page, '/messaging/templates/create');
    const state = page.getByTestId('save-state');
    await expect(state).toHaveText('Not saved yet');
    await expect(state).toHaveAttribute('data-state', 'clean');
    await page.getByTestId('cancel').click();
    await expect(page).toHaveURL(/\/messaging\/templates$/);
    await expect(dialog(page)).toHaveCount(0);
});
