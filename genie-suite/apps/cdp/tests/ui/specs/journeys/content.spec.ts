import { expect, open, test } from '../../fixtures';

/**
 * Banners and Pop-ups journeys (D6): staff add a banner in the editor and find it at the end of the homepage's banners;
 * showing a second pop-up on a platform hides the one there. They run after every read-only spec (the journeys project).
 */
test('staff add a banner, and it is last on the homepage, shown', async ({ page }) => {
    await open(page, '/content');
    await page.getByTestId('add-banner').click();
    await expect(page).toHaveURL(/\/content\/create\?type=banner$/);
    await expect(page.getByTestId('where-banner')).toBeVisible();

    await page.getByTestId('content-message').fill('Lunch sets from RM12');
    await page.getByTestId('swatch-9f1239').click();
    await page.getByTestId('content-button').click();
    await page.getByTestId('content-button-membership').click();
    await page.getByTestId('save-content').click();

    await expect(page).toHaveURL(/\/content\?on=app$/);
    await expect(page.locator('[data-sonner-toast]').first()).toContainText('Banner created on the Mobile App; everyone sees it');
    const last = page.getByTestId('content-banners').locator('[data-test^="content-row-"]').last();
    await expect(last).toContainText('Lunch sets from RM12');
    await expect(last.locator('[data-test^="shown-"]')).toBeChecked();
});

test('a new pop-up shown on the Mobile App hides the one shown there, and the toast says so', async ({ page }) => {
    await open(page, '/content/create?type=popup');
    await page.getByTestId('content-message').fill('Try our new laksa');
    await page.getByTestId('content-button').click();
    await page.getByTestId('content-button-menu').click();
    await page.getByTestId('save-content').click();

    await expect(page).toHaveURL(/\/content\?on=app$/);
    await expect(page.locator('[data-sonner-toast]').first()).toContainText('Now hidden, as one pop-up shows on each platform: “Free delivery this weekend”');

    const popups = page.getByTestId('content-popups');
    await expect(popups.locator('[data-test^="content-row-"]', { hasText: 'Free delivery this weekend' }).locator('[data-test^="shown-"]')).not.toBeChecked();
    await expect(popups.locator('[data-test^="content-row-"]', { hasText: 'Try our new laksa' }).locator('[data-test^="shown-"]')).toBeChecked();
});
