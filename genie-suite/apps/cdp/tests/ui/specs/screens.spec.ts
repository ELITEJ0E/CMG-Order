import { expect, open, test } from '../fixtures';

/**
 * Pixel baselines, kept to a few complex cards whose layout the rules elsewhere cannot describe. Every intended design
 * change shows here as a difference to look at and re-approve: pnpm test:ui --update-snapshots.
 */
test('Members and Points by Tier', async ({ page }) => {
    await open(page, '/loyalty/analytics');
    const card = page.locator('.midfi-surface--panel', { has: page.getByTestId('tiers') });
    await expect(card).toHaveScreenshot('tier-mix.png', {
        mask: [card.locator('.tabular-nums')],
        maxDiffPixelRatio: 0.01,
        animations: 'disabled',
    });
});
