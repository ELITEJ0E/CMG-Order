import { expect, open, test } from '../fixtures';

/**
 * The measure kit (prototype v1.1 `shell.js` `trendPage`, `pbar`; W2): Compare with ticks every figure at once, each
 * in a colour of its own and on its unit's scale, the key naming the right scale and each scale of its own; the
 * period bar pinned under the top bar as the page scrolls, its pills the shared Period and Compare filter's (W16)
 * without hover text; and no change against nothing on a figure card or a measure's head.
 */

test('Compare with ticks every figure at once, each in a colour of its own, a third unit on its own scale', async ({ page }) => {
    await open(page, '/campaigns/performance/members-messaged?period=91');
    const card = page.getByTestId('measure-trend');
    const boxes = card.locator('[data-test^="compare-with-"]');
    const count = await boxes.count();
    expect(count).toBeGreaterThanOrEqual(5);

    for (let index = 0; index < count; index++) {
        await boxes.nth(index).click();
    }

    // Nothing is held back: every box is ticked, and every line is drawn beside the figure.
    for (let index = 0; index < count; index++) {
        await expect(boxes.nth(index).locator('input')).toBeChecked();
    }

    await expect(card.locator('.trend-line')).toHaveCount(count + 1);

    const colours = await card.locator('.trend-line').evaluateAll((paths) => paths.map((path) => getComputedStyle(path).stroke));
    expect(new Set(colours).size).toBe(colours.length);

    // Members Messaged is a count: Response Rate takes the right axis, the amounts and the ROI scales of their own.
    const legend = card.getByTestId('trend-legend');
    await expect(legend).toContainText('Ordered After');
    await expect(legend).not.toContainText('Ordered After (');
    await expect(legend).toContainText('Response Rate (right scale)');
    await expect(legend).toContainText('Attributable Sales (own scale)');
    await expect(legend).toContainText('Overall ROI (own scale)');
});

test('Member Sales beside Member Orders and Member AOV: the second unit on the right, the third on its own scale (OR-15)', async ({ page }) => {
    await open(page, '/orders/contribution/member-sales?period=91');
    const card = page.getByTestId('measure-trend');

    await card.getByTestId('compare-with-memberOrders').click();
    await card.getByTestId('compare-with-memberAov').click();

    const legend = card.getByTestId('trend-legend');
    await expect(legend).toContainText('Member Orders (right scale)');
    await expect(legend).toContainText('Member AOV (own scale)');
    await expect(card.locator('.trend-ylab--right').first()).toBeVisible();
});

test("Voucher Performance's figure pages offer v1.1's Compare with, and each ticked figure draws a line over a year of uses (VC-5 to VC-8)", async ({ page }) => {
    for (const [slug, figures] of [
        ['vouchers-used', ['Vouchers Issued', 'Use Rate']],
        ['discount-given', ['Voucher Order Sales', 'Vouchers Used']],
        ['voucher-order-sales', ['Discount Given', 'Vouchers Used']],
        ['voucher-roi', ['Discount Given', 'Use Rate']],
    ] as const) {
        await open(page, `/vouchers/performance/${slug}?period=91`);
        const card = page.getByTestId('measure-trend');
        const boxes = card.locator('[data-test^="compare-with-"]');
        await expect(boxes, slug).toHaveText([...figures]);

        for (let index = 0; index < figures.length; index++) {
            await boxes.nth(index).click();
        }

        await expect(card.locator('.trend-line'), slug).toHaveCount(figures.length + 1);
    }
});

test("Loyalty Performance's figure pages offer v1.1's Compare with, on the right scale unless the prototype says left (LR-3 to LR-9)", async ({ page }) => {
    for (const [slug, figures, right] of [
        ['points-issued', ['Points Used'], true],
        ['points-used', ['Points Issued', 'Points Expired'], true],
        ['points-expired', ['Points Used', 'Points Issued'], false],
        ['points-outstanding', ['Points Issued', 'Points Used'], true],
        ['redeeming-members', ['Points Used'], true],
        ['estimated-liability', [], false],
        ['redemption-rate', [], false],
    ] as const) {
        await open(page, `/loyalty/performance/${slug}?period=91`);
        const card = page.getByTestId('measure-trend');
        const boxes = card.locator('[data-test^="compare-with-"]');
        await expect(boxes, slug).toHaveText([...figures]);

        for (let index = 0; index < figures.length; index++) {
            await boxes.nth(index).click();
        }

        await expect(card.locator('.trend-line'), slug).toHaveCount(figures.length + 1);

        if (figures.length > 0) {
            const legend = card.getByTestId('trend-legend');
            await (right ? expect(legend, slug).toContainText(`${figures[0]} (right scale)`) : expect(legend, slug).not.toContainText('(right scale)'));
        }
    }
});

test("Points Used's Points to cash opens the Cash Uses drawer: its figures, the channels and the latest uses (LR-4)", async ({ page }) => {
    await open(page, '/loyalty/performance/points-used?period=91');
    const breakdown = page.getByTestId('measure-breakdown');
    await expect(breakdown.locator('tbody tr').first()).toContainText('Points to cash');
    await expect(breakdown.getByTestId('breakdown-voucher')).toContainText('Points to voucher');

    await breakdown.getByTestId('breakdown-cash').getByRole('button', { name: 'Points to cash' }).click();
    const drawer = page.getByTestId('cash-uses-drawer');
    await expect(drawer.getByRole('heading', { name: 'Cash Uses' })).toBeVisible();
    await expect(drawer.getByTestId('cash-uses-conversion')).toContainText('100 points = RM');
    await expect(drawer.getByTestId('cash-uses-points')).not.toContainText(/^Points Spent\s*0$/);
    await expect(drawer.getByTestId('cash-uses-channels').locator('tbody tr').first()).toBeVisible();
    // The prototype's "Kiosk does not offer points-to-cash.": the till never takes points as cash.
    await expect(drawer.getByTestId('cash-uses-not-offered')).toHaveText('POS does not offer points-to-cash.');
    const uses = drawer.getByTestId('cash-uses-recent').locator('tbody tr');
    await expect(uses).toHaveCount(10);

    // A use opens its Member.
    await uses.first().click();
    await expect(page).toHaveURL(/preview=|\/members\//);
});

test('the period and compare pills are the shared filter\'s, with no hover text', async ({ page }) => {
    await open(page, '/lifecycle/active-members?period=28');
    const bar = page.getByTestId('period-picker');
    await expect(bar.locator('.filter-pill-label')).toHaveText(['Last 28 Days', 'Previous Period']);

    for (const pill of await bar.locator('.filter-pill-trigger').all()) {
        await expect(pill).not.toHaveAttribute('title');
    }

    // The Period popover (Period and Comparison Guidelines §5.1): the presets in their groups, then Custom Range; From
    // and To; the days with data; Cancel and Apply.
    await bar.locator('.filter-pill-trigger').first().click();
    const period = page.locator('.filter-period');
    await expect(period.locator('.filter-period-presets .filter-opt')).toHaveText([
        'Today',
        'Yesterday',
        'Last 7 Days',
        'Last 28 Days',
        'Last 91 Days',
        'This Month',
        'Last Month',
        'Year to Date',
        'Last 12 Months',
        'Custom Range',
    ]);
    await expect(period.locator('.filter-period-presets .filter-sep')).toHaveCount(3);
    await expect(period.locator('.filter-opt.is-sel')).toHaveText('Last 28 Days');
    await expect(period.locator('.filter-date-label')).toHaveText(['From', 'To']);
    await expect(period.locator('.filter-available')).toHaveText(/^Data available: \d{1,2} \w+ \d{4} – \d{1,2} \w+ \d{4}$/);
    await expect(period.getByRole('button', { name: 'Apply' })).toBeVisible();
    await period.getByRole('button', { name: 'Cancel' }).click();
    await expect(period).toBeHidden();

    // The Compare popover (§6.1): Previous Period, Previous Year and Custom Range; Match By only where it moves the
    // dates, which Previous Period on the last 28 days does not.
    await bar.locator('.filter-pill-trigger').nth(1).click();
    const compare = page.locator('.filter-compare');
    await expect(compare.locator('.filter-opt')).toHaveText(['Previous Period', 'Previous Year', 'Custom Range']);
    await expect(compare.locator('.filter-opt.is-sel')).toHaveText('Previous Period');
    await expect(compare.getByRole('radiogroup', { name: 'Match By' })).toHaveCount(0);
});

test('the period bar stays pinned under the top bar as the page scrolls', async ({ page }) => {
    test.skip((page.viewportSize()?.width ?? 0) < 768, 'From 768px wide, as the design system pins its filter bar.');

    // A short window, so the page has room to scroll.
    await page.setViewportSize({ width: page.viewportSize()!.width, height: 560 });
    await open(page, '/lifecycle/active-members?period=91');
    const bar = page.getByTestId('period-picker');
    const region = page.locator('[scroll-region]');
    const top = async (): Promise<number> => (await region.boundingBox())!.y;
    const pill = bar.locator('.filter-pill').first();

    const before = (await pill.boundingBox())!.y;
    await region.evaluate((element) => element.scrollTo(0, 600));
    await expect.poll(() => region.evaluate((element) => element.scrollTop)).toBeGreaterThan(0);

    // Pinned 12px under the top bar, the trend card gone under it.
    const pinned = (await pill.boundingBox())!.y;
    expect(pinned).toBeLessThan(before);
    expect(Math.round(pinned - (await top()))).toBe(12);
    await expect(bar).toBeInViewport();
});

test('a figure set against nothing shows no change and no comparison (VC-2)', async ({ page }) => {
    // Every page of figure cards and some measure heads; the seeded data leaves some figures with nothing before them
    // (the Campaign's one send 3 days ago), so the rule is met at least once.
    let unchanged = 0;

    for (const path of ['/vouchers/performance', '/campaigns/performance?period=28', '/referrals', '/loyalty/analytics', '/lifecycle', '/orders/contribution', '/orders/habits']) {
        await open(page, path);

        for (const card of await page.locator('.kpi-card').all()) {
            if ((await card.getByTestId('kpi-change').count()) === 0) {
                unchanged++;
                await expect(card, `${path}: ${await card.innerText()}`).not.toContainText('vs prev');
            }
        }
    }

    for (const path of ['/vouchers/performance/vouchers-used', '/campaigns/performance/members-messaged?period=28']) {
        await open(page, path);
        const head = page.getByTestId('measure-head');

        if ((await head.locator('.change-pill').count()) === 0) {
            unchanged++;
            await expect(head, path).not.toContainText('vs prev');
        }
    }

    expect(unchanged).toBeGreaterThan(0);
});

test('Orders per Member reads to two places on its card and its page, as v1.1 ("3.70")', async ({ page }) => {
    await open(page, '/orders/habits');
    const value = page.getByTestId('kpi-ordersPerMember').locator('.kpi-card-value');
    await expect(value).toHaveText(/^(\d+\.\d{2}|No orders)$/);

    await open(page, '/orders/habits/orders-per-member');
    await expect(page.getByTestId('measure-head').locator('.measure-fig')).toHaveText(/^\d+\.\d{2}$/);
});
