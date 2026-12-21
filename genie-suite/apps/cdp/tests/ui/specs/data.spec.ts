import { expect, open, seeded, test } from '../fixtures';

/**
 * The seeded data reaches the pages' last day. A gap there (a mart a day short) shows as zeros that every other check
 * passes, since a zero is a valid number.
 */
test('Recency counts the seeded Members on the last day of the dates', async ({ page }) => {
    await open(page, '/lifecycle/recency');
    const members = await page.getByTestId('bands').getByTestId('members').allTextContents();

    expect(members).toHaveLength(4);
    expect(members.reduce((sum, text) => sum + Number(text.replace(/,/g, '')), 0), 'Members across the four bands').toBeGreaterThan(0);
});

test('a regular\'s profile lists their delivery addresses, the primary first, and City is the primary\'s', async ({ page }) => {
    await open(page, `/members/${seeded().addressed}`);
    const addresses = page.getByTestId('delivery-addresses').locator('.addr');

    expect(await addresses.count(), 'the seeded regular keeps more than one address').toBeGreaterThan(1);
    await expect(addresses.first().getByTestId('address-primary')).toHaveText('Primary');
    await expect(addresses.nth(1).getByTestId('address-primary')).toHaveCount(0);
    await expect(addresses.first()).toContainText((await page.getByTestId('city').textContent())!.trim());
});
