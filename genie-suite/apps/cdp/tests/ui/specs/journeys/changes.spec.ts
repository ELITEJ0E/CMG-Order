import { expect, open, seeded, test } from '../../fixtures';

/**
 * The Change Log (HITL 64): a change staff make is listed, latest first, and Change Details shows each field before and
 * after. Other journeys change things at the same time, so this one finds its own change by the Member's ID.
 */
test('staff adjust a Member\'s points, and the Change Log lists it with its fields before and after', async ({ page }) => {
    const { member, memberCode } = seeded();

    await open(page, `/members/${member}`);
    await page.getByTestId('adjust-points').click();
    await page.getByTestId('adjust-add').click();
    await page.getByTestId('adjust-points-amount').fill('37');
    await page.getByTestId('adjust-points-note').click();
    await page.getByRole('option', { name: 'Service recovery' }).click();
    await page.getByTestId('save-adjustment').click();
    await expect(page.getByTestId('adjust-points-form')).toHaveCount(0);

    await open(page, '/change-log');
    await page.getByTestId('tab-points').click();
    await expect(page).toHaveURL(/area=points/);
    await page.getByPlaceholder('Search a record or a person').fill(memberCode);
    await expect(page).toHaveURL(new RegExp(`q=${memberCode}`));

    const row = page.getByTestId('list-table').locator('tbody tr').first();
    await expect(row).toContainText(`+37 points to ${memberCode}`);
    await expect(row).toContainText('Points adjustment');

    // The first change is chosen to begin with.
    await expect(row).toHaveClass(/is-selected/);
    const details = page.getByTestId('change-details');
    await expect(details.getByTestId('change-field-points')).toContainText('+37 points');
    await expect(details.getByTestId('change-field-reason')).toContainText('Service recovery');
    await expect(details.getByTestId('change-field-balance')).toContainText('points');
    await expect(details.getByTestId('change-open')).toHaveAttribute('href', `/members/${member}`);

});
