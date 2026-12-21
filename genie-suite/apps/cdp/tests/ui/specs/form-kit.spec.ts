import { dmy, expect, malaysianToday, open, seeded, test } from '../fixtures';

/**
 * The form kit's controls (CDP prototype v1.1 `kit-fields.js` `KIT_ENHANCE`, `ochipHtml`; SH-12, SH-13): a date typed or
 * picked as DD/MM/YYYY from the suite's calendar, which the keyboard works; a time picked from a list written "9:00pm";
 * choice cards the arrow keys move through. Nothing is saved: each form is left unsaved.
 */
test('a date is typed as DD/MM/YYYY, and a day that cannot be read gives way to the field’s day', async ({ page }) => {
    await open(page, '/members');
    await page.getByTestId('add-member').click();
    const birthday = page.getByTestId('add-member-birthday');
    await expect(birthday).toHaveAttribute('placeholder', 'DD/MM/YYYY');

    await birthday.fill('15/08/1990');

    // Day and month in one digit, or with dots, are read too, and written out whole on leaving the field.
    await birthday.fill('3.9.1990');
    await birthday.blur();
    await expect(birthday).toHaveValue('03/09/1990');

    // No 31 February: the field keeps its day.
    await birthday.fill('31/02/1990');
    await birthday.blur();
    await expect(birthday).toHaveValue('03/09/1990');
});

test('the calendar picks a day by mouse or keyboard, opens on the field’s day, and Escape leaves it as it was', async ({ page }) => {
    await open(page, '/members');
    await page.getByTestId('add-member').click();
    const birthday = page.getByTestId('add-member-birthday');
    const field = page.locator('[data-slot="date-field"]', { has: birthday });
    await birthday.fill('15/08/1990');

    // The button at the field's end, named by its field, opens the month of the field's day, the keyboard on that day.
    await field.getByRole('button', { name: 'Choose a date for Birthday', exact: true }).click();
    const calendar = page.getByRole('grid', { name: 'August 1990' });
    await expect(calendar).toBeVisible();
    await expect(calendar.locator('[data-day="1990-08-15"]')).toBeFocused();

    // Arrows move a day or a week, Page Down a month; Enter picks, and the keyboard goes back to the field.
    await page.keyboard.press('ArrowRight');
    await page.keyboard.press('ArrowDown');
    await expect(calendar.locator('[data-day="1990-08-23"]')).toBeFocused();
    await page.keyboard.press('PageDown');
    await expect(page.getByRole('grid', { name: 'September 1990' }).locator('[data-day="1990-09-23"]')).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('grid')).toHaveCount(0);
    await expect(birthday).toHaveValue('23/09/1990');
    await expect(birthday).toBeFocused();

    // The down arrow in the field opens it too; Escape closes it with the day unchanged.
    await page.keyboard.press('ArrowDown');
    await expect(page.locator('[data-day="1990-09-23"]')).toBeFocused();
    await page.keyboard.press('ArrowLeft');
    await page.keyboard.press('Escape');
    await expect(page.getByRole('grid')).toHaveCount(0);
    await expect(birthday).toHaveValue('23/09/1990');

    // A day clicked is picked.
    await field.getByRole('button', { name: 'Choose a date' }).click();
    await page.locator('[data-day="1990-09-04"]').click();
    await expect(birthday).toHaveValue('04/09/1990');
});

test('the calendar keeps to the days a field allows', async ({ page }) => {
    await open(page, '/loyalty/edit/points');
    const startsOn = page.getByTestId('starts-on');
    const field = page.locator('[data-slot="date-field"]', { has: startsOn });
    const today = malaysianToday();
    const yesterday = new Date(`${today}T00:00:00Z`);
    yesterday.setUTCDate(yesterday.getUTCDate() - 1);

    await startsOn.fill(dmy(today));
    await field.getByRole('button', { name: 'Choose a date' }).click();
    await expect(page.locator(`[data-day="${today}"]`)).toBeFocused();

    if (yesterday.getUTCMonth() === new Date(`${today}T00:00:00Z`).getUTCMonth()) {
        await expect(page.locator(`[data-day="${yesterday.toISOString().slice(0, 10)}"]`)).toBeDisabled();
    }

    await expect(page.getByRole('button', { name: 'Previous month' })).toBeDisabled();
    await page.keyboard.press('Escape');
});

test('a table’s date filter takes a typed or a picked day, and the calendar does not close the menu', async ({ page }) => {
    // v1.1 `tablefilter.js`: From and To side by side, each the kit's date field. All Orders' Date column.
    const days = (from: string, by: number): string => {
        const day = new Date(`${from}T00:00:00Z`);
        day.setUTCDate(day.getUTCDate() + by);

        return day.toISOString().slice(0, 10);
    };
    const today = malaysianToday();
    const typed = days(today, -40);
    const picked = `${typed.slice(0, 8)}15`;

    await open(page, '/transactions');
    await page.getByTestId('column-date').click();
    const menu = page.getByTestId('column-menu-date');
    const from = menu.getByTestId('filter-from');
    const to = menu.getByTestId('filter-to');
    await expect(menu).toBeVisible();

    // Two date fields on one row, inside the menu and the window.
    await expect(menu.locator('[data-slot="date-field"]')).toHaveCount(2);
    await expect(from).toHaveAttribute('placeholder', 'DD/MM/YYYY');
    const [one, two, frame] = await Promise.all([from.boundingBox(), to.boundingBox(), menu.boundingBox()]);
    expect(Math.abs(one!.y - two!.y)).toBeLessThan(2);
    expect(one!.x + one!.width).toBeLessThanOrEqual(two!.x);
    expect(two!.x + two!.width).toBeLessThanOrEqual(frame!.x + frame!.width);

    // Typed: From; its calendar opens on that month, and a click inside it (a month step, then a day) leaves the menu open.
    await from.fill(dmy(typed));
    await menu.getByRole('button', { name: 'Choose a date for From', exact: true }).click();
    const calendar = page.getByRole('grid');
    await expect(calendar).toBeVisible();
    await page.getByRole('button', { name: 'Next month' }).click();
    await expect(calendar).toBeVisible();
    await expect(menu).toBeVisible();
    await page.getByRole('button', { name: 'Previous month' }).click();
    await page.locator(`[data-day="${picked}"]`).click();
    await expect(calendar).toHaveCount(0);
    await expect(menu).toBeVisible();
    await expect(from).toHaveValue(dmy(picked));

    // Escape closes the calendar only; a second Escape closes the menu.
    await menu.getByRole('button', { name: 'Choose a date for To', exact: true }).click();
    await expect(calendar).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(calendar).toHaveCount(0);
    await expect(menu).toBeVisible();

    // Typed: To. Apply writes both days to the URL as YYYY-MM-DD and closes the menu.
    await to.fill(dmy(today));
    await menu.getByTestId('filter-apply').click();
    await expect(menu).toHaveCount(0);
    await expect(page).toHaveURL((url) => url.searchParams.get('filter[date]') === `${picked}..${today}`);
    await expect(page.getByTestId('column-date')).toHaveClass(/is-filtered/);

    // Reopened, the boxes show the filter's days; Clear Filter takes it off.
    await page.getByTestId('column-date').click();
    await expect(from).toHaveValue(dmy(picked));
    await expect(to).toHaveValue(dmy(today));
    await menu.getByTestId('filter-clear').click();
    await expect(page.getByTestId('column-date')).not.toHaveClass(/is-filtered/);
    await expect(page).toHaveURL((url) => !url.searchParams.has('filter[date]'));
});

test('a time is picked from a list written as 9:00pm', async ({ page }) => {
    await open(page, '/messaging/rules');
    await page.getByTestId('edit-limits').click();

    await page.getByTestId('quiet-from').click();
    await expect(page.getByTestId('quiet-from-21:00')).toHaveText('9:00pm');
    await expect(page.getByTestId('quiet-from-00:00')).toHaveText('12:00am');
    await page.getByTestId('quiet-from-21:00').click();
    await expect(page.getByTestId('quiet-from')).toContainText('9:00pm');

    // The down arrow on the field opens the list too.
    await page.getByTestId('quiet-until').focus();
    await page.keyboard.press('ArrowDown');
    await expect(page.getByTestId('quiet-until-08:00')).toBeVisible();
    await page.keyboard.press('Escape');
});

test('choice cards are a radio group the arrow keys move through, the dot at the left', async ({ page }) => {
    await open(page, '/messaging/rules');
    await page.getByTestId('edit-order').click();

    const group = page.getByRole('radiogroup', { name: 'Channel Order' });
    const radios = group.getByRole('radio');
    await expect(radios).toHaveCount(2);
    const first = (await radios.nth(0).isChecked()) ? 0 : 1;
    const other = 1 - first;

    // Two cards side by side on a desktop, the dot left of the title.
    const card = group.locator('.ochip').nth(0);
    const dot = await card.locator('.ochip-rad').boundingBox();
    const title = await card.locator('b').boundingBox();
    expect(dot!.x).toBeLessThan(title!.x);

    await radios.nth(first).focus();
    await page.keyboard.press(first === 0 ? 'ArrowRight' : 'ArrowLeft');
    await expect(radios.nth(other)).toBeChecked();
    await expect(group.locator('.ochip').nth(other)).toHaveClass(/\bon\b/);
    await page.keyboard.press(first === 0 ? 'ArrowLeft' : 'ArrowRight');
    await expect(radios.nth(first)).toBeChecked();
});

test('a Test Phone’s name wraps beside its switch and Remove, which keep their width, under the column’s label', async ({ page, isMobile }) => {
    // A Member's phone under a long name, removed again at the end, so Send Test elsewhere never sees it; each width its
    // own Member, since both run at once and a phone is listed once.
    await open(page, `/members/${isMobile ? seeded().member : seeded().consented}`);
    const phone = (await page.getByTestId('member-heading').textContent())!.trim();
    await open(page, '/messaging/test-phones');
    await page.getByTestId('add-test-phone').click();
    await page.getByTestId('test-phone-name').fill('Suria KLCC counter, test account');
    await page.getByTestId('test-phone').fill(phone);
    await page.getByTestId('save-test-phone').click();
    const row = page.locator('[data-test^="test-phone-"]', { hasText: 'Suria KLCC counter' });
    await expect(row).toBeVisible();

    const name = (await row.locator('.mac-row-k').boundingBox())!;
    const line = (await row.locator('.mac-row-d').boundingBox())!;
    const actions = (await row.locator('.tp-acts').boundingBox())!;
    expect(name.x + name.width).toBeLessThanOrEqual(actions.x);
    expect(line.x + line.width).toBeLessThanOrEqual(actions.x);
    await expect(page.locator('.tp-head .tp-sw')).toBeVisible();

    await row.getByTestId('remove-test-phone').click();
    await expect(row).toHaveCount(0);
});
