import type { Locator, Page } from '@playwright/test';
import { expect, open, test } from '../fixtures';

/**
 * A record table's figures sort from their headers (CDP prototype v1.1 T12): high to low, low to high, then back to the
 * table's own order. A long list's headings stay in view as the page scrolls past them (v1.1 thStick).
 */
const bandOrder = (page: Page): Promise<string[]> =>
    page.locator('[data-test="bands"] tbody tr').evaluateAll((rows) => rows.map((row) => row.getAttribute('data-test') ?? ''));

const figures = (rows: Locator): Promise<number[]> => rows.evaluateAll((cells) => cells.map((cell) => Number((cell.textContent ?? '').replace(/[^\d.-]/g, ''))));

test("Recency's bands sort by Members both ways from the header, and a third click restores the bands' order", async ({ page }) => {
    await open(page, '/lifecycle/recency');
    const own = await bandOrder(page);
    const members = page.locator('[data-test="bands"] tbody td[data-test="members"]');
    const sort = page.getByTestId('sort-members');

    await sort.click();
    const high = await figures(members);
    expect(high).toEqual([...high].sort((a, b) => b - a));
    await expect(sort.locator('xpath=..')).toHaveAttribute('aria-sort', 'descending');

    await sort.click();
    const low = await figures(members);
    expect(low).toEqual([...low].sort((a, b) => a - b));

    await sort.click();
    expect(await bandOrder(page)).toEqual(own);
});

test("a long list's headings stay in view as the page scrolls past them", async ({ page }) => {
    await open(page, '/members');
    const table = page.getByTestId('list-table');
    const head = table.locator('thead th').first();
    const rows = table.locator('tbody tr');

    test.skip((await table.evaluate((el) => (el as HTMLElement).offsetHeight)) <= 360, 'The seeded list is too short to hold its header');

    // Scroll so a row well down the list is at the top of the view.
    await rows.nth(Math.min(8, (await rows.count()) - 3)).evaluate((row) => row.scrollIntoView({ block: 'start' }));
    await expect(table).toHaveClass(/is-held/);

    const box = (await head.boundingBox())!;
    const line = await page.evaluate(() => {
        const bars = [...document.querySelectorAll<HTMLElement>('[data-pinned-bar], .wt-bar')].filter((bar) => bar.getBoundingClientRect().height > 0);
        const region = document.querySelector<HTMLElement>('[scroll-region]')!.getBoundingClientRect().top;

        return bars.reduce((at, bar) => {
            const one = bar.getBoundingClientRect();

            return one.top <= at + 1 && one.bottom > at && getComputedStyle(bar).position !== 'static' ? one.bottom : at;
        }, Math.max(0, region));
    });
    expect(Math.abs(box.y - line)).toBeLessThanOrEqual(1);

    // Scrolled sideways, the first column stays at the left (v1.1 `.tl-t td:first-child`), its held heading over it, and
    // every held heading over the frozen column's rows.
    const wrap = table.locator('xpath=ancestor::*[contains(@class, "data-tbl-wrap")][1]');
    const wide = await wrap.evaluate((el) => el.scrollWidth > el.clientWidth);

    if (wide) {
        await wrap.evaluate((el) => (el.scrollLeft = 160));
        const left = (await wrap.boundingBox())!.x;
        const firstCell = table.locator('tbody tr').nth(Math.min(8, (await rows.count()) - 3)).locator('td').first();
        expect(Math.abs((await firstCell.boundingBox())!.x - left)).toBeLessThanOrEqual(1);
        expect(Math.abs((await head.boundingBox())!.x - left)).toBeLessThanOrEqual(1);
        // Just right of the frozen column, at the held heading's height.
        const frozen = (await head.boundingBox())!;
        const topmost = await page.evaluate(([x, y]) => document.elementFromPoint(x, y)?.closest('th, td')?.tagName, [frozen.x + frozen.width + 4, frozen.y + frozen.height / 2]);
        expect(topmost).toBe('TH');
        await wrap.evaluate((el) => (el.scrollLeft = 0));
    }

    // Back at the top, the header is the table's own again.
    await table.evaluate((el) => el.scrollIntoView({ block: 'end' }));
    await page.evaluate(() => {
        document.querySelector('[scroll-region]')!.scrollTop = 0;
        window.scrollTo(0, 0);
    });
    await expect(table).not.toHaveClass(/is-held/);
});
