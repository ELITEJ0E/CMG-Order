import { expect, open, seeded, test } from '../../fixtures';

/**
 * A change saved in a record's slide-in shows in the list under it at once (v1.1 `slidein.js` `changed` → `redraw`).
 * The Voucher is paused and resumed again, so the data ends as it began.
 */
test('staff pause a Voucher in its slide-in, and All Vouchers shows it paused at once', async ({ page }) => {
    const { voucher } = seeded();
    await open(page, '/vouchers');
    const link = page.getByTestId(`voucher-${voucher}`);
    const sheet = page.getByTestId('record-slide-in');
    const frame = page.frameLocator('[data-test="record-frame"]');
    // The Paused tab, which the list counts from the Vouchers it holds.
    await page.getByTestId('tab-paused').click();
    await expect(link).toHaveCount(0);
    await page.getByTestId('tab-all').click();

    // In the slide-in, Pause and Resume are More's items, as v1.1's `voucher.html` (`CAN_PAUSE && window.__EMBED`).
    await link.click();
    await frame.getByTestId('voucher-more').click();
    await frame.getByTestId('pause-voucher').click();
    await expect(frame.getByTestId('paused-notice')).toBeVisible();
    // The list behind, redrawn with the slide-in still open.
    await expect(page.getByTestId(`voucher-${voucher}-stage`)).toHaveText('Paused');
    await expect(sheet).toBeVisible();
    await page.getByTestId('record-close').click();
    await expect(sheet).toHaveCount(0);
    await page.getByTestId('tab-paused').click();
    await expect(link).toBeVisible();

    await link.click();
    await frame.getByTestId('voucher-more').click();
    await frame.getByTestId('resume-voucher').click();
    await expect(frame.getByTestId('paused-notice')).toHaveCount(0);
    await page.keyboard.press('Escape');
    await expect(sheet).toHaveCount(0);
    await expect(link).toHaveCount(0);
});

/**
 * In an Automation's slide-in, Turn Off asks in a dialog that covers the window, not the 400 wide frame (v1.1
 * `shell.js` `lift`); its toast shows on the window with its Undo (`__esToast`), and the list behind shows the change
 * at once. The Undo turns it on again, so the data ends as it began.
 */
test('staff turn an Automation off in its slide-in: the dialog covers the window, the toast shows outside, and Undo works there', async ({ page }) => {
    const id = seeded().automation;
    await open(page, `/automations?preview=automation:${id}`);
    const sheet = page.getByTestId('record-slide-in');
    const frameBox = page.getByTestId('record-frame');
    const frame = page.frameLocator('[data-test="record-frame"]');
    const viewport = page.viewportSize()!;
    await expect(frame.getByTestId('automation-status')).toHaveText('On');
    const narrow = (await frameBox.boundingBox())!;
    expect(narrow.width).toBeLessThanOrEqual(400);

    await frame.getByTestId('turn-off').click();
    const dialog = frame.getByTestId('turn-off-dialog');
    await expect(dialog).toBeVisible();
    // The frame covers the window and the dialog sits at its centre, wider than the slide-in would allow.
    await expect.poll(async () => (await frameBox.boundingBox())!.width).toBe(viewport.width);
    const box = (await dialog.boundingBox())!;
    expect(box.x + box.width / 2).toBeCloseTo(viewport.width / 2, -1);
    // The record stays drawn where the slide-in is, one column of cards.
    const inner = page.frames().find((one) => one.name() === 'cdp-record')!;
    expect(await inner.evaluate(() => getComputedStyle(document.querySelector('.rec-cols')!).gridTemplateColumns.split(' ').length)).toBe(1);
    expect(await inner.evaluate(() => Math.round(document.getElementById('app')!.getBoundingClientRect().left))).toBe(Math.round(narrow.x));

    await frame.getByTestId('turn-off-confirm').click();
    await expect(dialog).toHaveCount(0);
    await expect.poll(async () => (await frameBox.boundingBox())!.width).toBe(narrow.width);
    await expect(frame.getByTestId('automation-status')).toHaveText('Off');

    // The toast on the window, none in the frame; the list behind already off.
    const toast = page.locator('[data-sonner-toast]').filter({ hasText: 'is off. Queued messages were cancelled.' });
    await expect(toast).toBeVisible();
    await expect(frame.locator('[data-sonner-toast]')).toHaveCount(0);
    await expect(page.getByTestId(`automation-status-${id}`)).toHaveText('Off');
    await expect(sheet).toBeVisible();

    // Undo from the window: the list and the record both on again, the slide-in still open.
    await toast.getByRole('button', { name: 'Undo' }).click();
    await expect(page.getByTestId(`automation-status-${id}`)).toHaveText('On');
    await expect(frame.getByTestId('automation-status')).toHaveText('On');
    await expect(sheet).toBeVisible();
    await expect(page).toHaveURL(new RegExp(`preview=automation%3A${id}`));
});
