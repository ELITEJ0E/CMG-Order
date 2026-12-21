import AxeBuilder from '@axe-core/playwright';
import { expect, open, seeded, test } from '../fixtures';
import { pages, pathOf } from '../pages';

/**
 * Rules every page keeps, at desktop and phone width. One load per page and size; each rule is a soft check, so a
 * failure lists every rule the page breaks.
 */
for (const entry of pages) {
    test(`${entry.name} keeps the page rules`, async ({ page, isMobile }) => {
        const failed: string[] = [];
        page.on('response', (r) => r.status() >= 500 && failed.push(`${r.status()} ${r.url()}`));
        page.on('requestfailed', (r) => failed.push(`${r.failure()?.errorText} ${r.url()}`));

        await open(page, pathOf(entry, seeded()));

        // Against the screen's own width, not innerWidth: a phone widens its layout viewport to fit a page that is too
        // wide, so innerWidth grows with the overflow and the difference reads 0.
        const screen = page.viewportSize()!.width;
        const overflow = await page.evaluate((width) => document.documentElement.scrollWidth - width, screen);
        expect.soft(overflow, 'pixels the page is wider than the screen').toBeLessThanOrEqual(0);

        expect.soft(failed, 'failed requests').toEqual([]);

        // Text cut off by a box that hides its overflow, other than an intended ellipsis.
        const clipped = await page.evaluate(() =>
            [...document.querySelectorAll('main *')]
                .filter((el) => {
                    const style = getComputedStyle(el);
                    const hides = style.overflowX === 'hidden' || style.overflowX === 'clip';
                    const text = [...el.childNodes].some((n) => n.nodeType === Node.TEXT_NODE && n.textContent!.trim());
                    // Screen-reader text is clipped to a pixel on purpose.
                    const forScreenReaders = el.getBoundingClientRect().width <= 1;

                    return hides && text && !forScreenReaders && style.textOverflow !== 'ellipsis' && el.scrollWidth > el.clientWidth + 1;
                })
                .map((el) => `${el.tagName.toLowerCase()}.${[...el.classList].join('.')}: "${el.textContent!.trim().slice(0, 40)}"`),
        );
        expect.soft(clipped, 'text cut off').toEqual([]);

        // The sidebar lights the one item the page belongs to (on phones it is a closed sheet).
        if (!isMobile) {
            const lit = await page.locator('[data-test^="rail-page-"][aria-current="page"]').allTextContents();
            expect.soft(lit.map((t) => t.trim()), 'sidebar items lit').toHaveLength(1);
        }

        // Every control has a name: screen readers need it, and the journeys find fields by it.
        const { violations } = await new AxeBuilder({ page }).include('main').withRules(['label', 'button-name', 'link-name', 'aria-input-field-name', 'select-name']).analyze();
        expect.soft(violations.flatMap((v) => v.nodes.map((n) => `${v.id}: ${n.target.join(' ')}`)), 'controls without a name').toEqual([]);
    });
}
