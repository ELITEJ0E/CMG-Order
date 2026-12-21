import { expect, open, seeded, test } from '../fixtures';

/**
 * The Segment page (CDP prototype v1.1 `segment.html`), at both sizes. Used In's Campaign column keeps room for the
 * name on a phone, as v1.1 keeps Campaign and Status in view and scrolls the rest (F3 verifier: it had shrunk to 0px).
 */
test('Used In keeps the Campaign name readable, the rest scrolling sideways', async ({ page }) => {
    await open(page, `/segments/${seeded().segment}`);
    const name = page.getByTestId('used-in').locator('tbody tr').first().locator('td').first();

    expect((await name.boundingBox())!.width).toBeGreaterThanOrEqual(240);
    await expect(name.locator('.seg-name b')).toBeVisible();
    await expect(page.getByTestId('segment-status')).toHaveText('In Use');
});

test('a Segment that has not run yet says its first run is in progress, in place of an empty trend (W15)', async ({ page }) => {
    // The UI data records no runs: every Segment waits on its first.
    await open(page, `/segments/${seeded().segment}`);

    await expect(page.getByTestId('segment-trend').getByTestId('trend-empty')).toHaveText('First run in progress: the trend starts once it lands.');
});

test('the Members tab says how many of those who match can be messaged (v1.1 SG-4)', async ({ page }) => {
    await open(page, `/segments/${seeded().segment}?tab=members`);

    await expect(page.getByTestId('members').locator('.panel-desc')).toHaveText(/^Showing \d+ of [\d,]+ members who match the rule \([\d,]+ can be messaged\), as at /);
});

test("a Prebuilt Segment's ⋯ menu offers Duplicate alone: Genie keeps it, so it is not archived", async ({ page }) => {
    await open(page, `/segments/${seeded().segmentAutomated}`);

    await page.getByTestId('segment-more').click();
    await expect(page.getByTestId('duplicate-segment')).toBeVisible();
    await expect(page.getByTestId('archive-segment')).toHaveCount(0);
    await expect(page.getByTestId('restore-segment')).toHaveCount(0);
});

test("Duplicate opens the builder on an unsaved copy, named for its source, and Cancel goes back to it (v1.1 PV-34)", async ({ page }) => {
    await open(page, `/segments/${seeded().segmentAutomated}`);
    const source = ((await page.getByTestId('page-trail-name').textContent()) ?? '').trim();

    await page.getByTestId('segment-more').click();
    await page.getByTestId('duplicate-segment').click();
    await expect(page).toHaveURL(new RegExp(`/segments/create\\?copy=${seeded().segmentAutomated}$`));
    await expect(page).toHaveTitle(/^Duplicate Segment/);
    await expect(page.getByTestId('segment-name')).toHaveValue(new RegExp(`^Copy of ${source.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}( \\(\\d+\\))?$`));
    await expect(page.getByTestId('cancel')).toHaveAttribute('href', `/segments/${seeded().segmentAutomated}`);
});

test('the Last Seen column reads days, as v1.1 does: "42d" (PV-35)', async ({ page }) => {
    await open(page, `/segments/${seeded().segment}?tab=members`);
    const cells = page.getByTestId('members').locator('tbody tr td:nth-child(3)');

    await expect(cells.first()).toBeVisible();

    for (const text of await cells.allInnerTexts()) {
        expect(text.trim()).toMatch(/^(\d[\d,]*d|Never visited)$/);
    }
});

test('All Segments keeps its search when staff come back to it in the same session (PV-27)', async ({ page }) => {
    await open(page, '/segments/library');
    await page.getByTestId('list-search').fill('Regulars');
    await expect(page.getByTestId('segments-card').locator('tbody tr').first()).toContainText('Regulars');

    await open(page, '/segments');
    await open(page, '/segments/library');
    await expect(page.getByTestId('list-search')).toHaveValue('Regulars');
});

test('Compare Segments shows the picked Segments side by side, under Segment Performance (PV-28)', async ({ page }) => {
    await open(page, `/segments/compare?s=${seeded().segment},${seeded().segmentAutomated}`);

    await expect(page.locator('h1').first()).toHaveText('Compare Segments');
    const cards = page.getByTestId('side-by-side').locator('.sbs-card');
    await expect(cards).toHaveCount(2);

    for (const figure of ['members', 'visitsPerMonth', 'spendPerVisit', 'salesPerMonth']) {
        await expect(cards.first().getByTestId(`side-${figure}`)).toBeVisible();
    }

    await expect(cards.first().getByTestId('side-rule')).not.toHaveText('');

    // The side menu, lit on Segment Performance; on a phone it is folded away.
    if (test.info().project.name !== 'phone') {
        await expect(page.getByTestId('rail-page-segment-performance')).toHaveAttribute('aria-current', 'page');
    }
});
