import { expect, open, test } from '../../fixtures';

/**
 * Messaging Setup (CDP prototype v1.1 `whatsapp-templates.html`, `messaging-settings.html`, `message-credits.html`,
 * `test-phones.html`; W12): every template under All, filtered by Status; each save toasts with an Undo that puts
 * back what was there; each paid channel's rate.
 */
test('WhatsApp Templates opens on All, sorted by Status, and filters by Status (CP-39, CP-40)', async ({ page }) => {
    await open(page, '/messaging/templates');
    await expect(page.getByTestId('tab-all')).toHaveAttribute('aria-selected', 'true');
    await expect(page.locator('.status-chip').first()).toHaveText('Approved');
    // Waiting and Rejected templates are listed under All too.
    await expect(page.locator('.status-chip', { hasText: 'Rejected' }).first()).toBeVisible();

    // Status is a column filter, as Category and From are.
    await page.getByTestId('column-status').click();
    await page.getByTestId('column-menu-status').getByText('Rejected', { exact: true }).click();
    await page.keyboard.press('Escape');
    await expect(page.locator('.status-chip', { hasText: 'Rejected' }).first()).toBeVisible();
    await expect(page.locator('.status-chip').filter({ hasNotText: 'Rejected' })).toHaveCount(0);
});

test('saving Limits toasts with an Undo that puts the old limits back (CP-42)', async ({ page }) => {
    await open(page, '/messaging/rules');
    const before = (await page.getByTestId('weekly-limit').textContent())!.trim();

    await page.getByTestId('edit-limits').click();
    const cap = page.getByTestId('cap-messages');
    await cap.fill(String(Number(before.match(/\d+/)![0]) + 1));
    await page.getByTestId('save-rules').click();
    await expect(page.getByTestId('weekly-limit')).not.toHaveText(before);

    await page.locator('[data-sonner-toast]').filter({ hasText: 'Messaging rules saved' }).getByRole('button', { name: 'Undo' }).click();
    await expect(page.getByTestId('weekly-limit')).toHaveText(before);
});

test('adding and removing a Test Phone each toast with an Undo (CP-46)', async ({ page }) => {
    await open(page, '/messaging/test-phones');
    await page.getByTestId('add-test-phone').click();
    await page.getByTestId('test-phone-name').fill('Undo check');
    await page.getByTestId('test-phone').fill('19-876 5432');
    await page.getByTestId('save-test-phone').click();
    const row = page.locator('[data-test^="test-phone-"]', { hasText: 'Undo check' });
    await expect(row).toBeVisible();

    // Undo on Add takes it off.
    await page.locator('[data-sonner-toast]').filter({ hasText: 'Test phone added' }).getByRole('button', { name: 'Undo' }).click();
    await expect(row).toHaveCount(0);

    // Removed, its Undo puts the same phone back in its place, with its name and its switch (`test-phones.html`).
    for (const [name, phone] of [
        ['Undo check', '19-876 5432'],
        ['Order check', '19-876 5433'],
    ]) {
        await page.getByTestId('add-test-phone').click();
        await page.getByTestId('test-phone-name').fill(name);
        await page.getByTestId('test-phone').fill(phone);
        await page.getByTestId('save-test-phone').click();
        await expect(page.locator('[data-test^="test-phone-"]', { hasText: name })).toBeVisible();
    }

    await row.getByTestId('preselect-test-phone').click();
    await expect(row.getByTestId('preselect-test-phone')).toHaveAttribute('aria-checked', 'false');
    const order = async (): Promise<string[]> =>
        (await page.getByTestId('test-phones').locator('[data-test^="test-phone-"]').evaluateAll((rows) => rows.map((one) => one.getAttribute('data-test') ?? ''))).filter((key) =>
            /^test-phone-\d+$/.test(key),
        );
    const before = await order();
    const id = await row.getAttribute('data-test');
    expect(before.indexOf(id!)).toBeLessThan(before.length - 1);

    await row.getByTestId('remove-test-phone').click();
    await expect(row).toHaveCount(0);
    await page.locator('[data-sonner-toast]').filter({ hasText: 'Undo check removed' }).getByRole('button', { name: 'Undo' }).click();
    await expect(row).toBeVisible();
    await expect(row).toHaveAttribute('data-test', id!);
    await expect(row.getByTestId('preselect-test-phone')).toHaveAttribute('aria-checked', 'false');
    await expect.poll(order).toEqual(before);

    for (const name of ['Undo check', 'Order check']) {
        const added = page.locator('[data-test^="test-phone-"]', { hasText: name });
        await added.getByTestId('remove-test-phone').click();
        await expect(added).toHaveCount(0);
    }
});

test('Message Credits gives each paid channel\'s rate (CP-44)', async ({ page }) => {
    await open(page, '/messaging/credits');
    await expect(page.getByTestId('spend-whatsapp')).toContainText(/\(RM\s?0\.\d{2} each\)/);
    await expect(page.getByTestId('spend-sms')).toContainText(/parts, RM\s?0\.\d{2} each\)/);
});
