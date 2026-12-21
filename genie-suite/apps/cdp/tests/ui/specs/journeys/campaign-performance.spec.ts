import { expect, open, seeded, test } from '../../fixtures';

/**
 * Campaign Performance and its figure pages (CDP prototype v1.1 `campaign-performance.html`, `campaign-trends.js`;
 * K9), on the seeded Win Back This Week (one send 3 days ago, RM 184 from three of its eight Members) and the Welcome
 * Automation's runs. Read-only: it changes nothing another journey reads.
 */
test('a figure card opens its page, where Compare with sets other figures beside it, each unit on its own scale', async ({ page }) => {
    // The sidebar's Campaigns group leads with it (prototype v1.1 `shell.js` NAV; K10).
    await open(page, '/campaigns');
    await page.locator('[data-sidebar="sidebar"]').first().locator('[data-test="rail-page-campaign-performance"]').click();
    await expect(page).toHaveURL(/\/campaigns\/performance$/);

    await page.getByTestId('kpi-attributable-sales').click();
    // The default period, the last 28 days, is left out of the URL.
    await expect(page).toHaveURL(/\/campaigns\/performance\/attributable-sales$/);

    const card = page.getByTestId('measure-trend');
    const lines = card.locator('.trend-line');
    await expect(lines).toHaveCount(1);

    // Total Cost shares the figure's scale; Ordered After takes the right one; Response Rate a scale of its own.
    await card.getByTestId('compare-with-cost').click();
    await card.getByTestId('compare-with-ordered').click();
    await card.getByTestId('compare-with-rate').click();
    await expect(lines).toHaveCount(4);
    const legend = card.getByTestId('trend-legend');
    await expect(legend).toContainText('Total Cost');
    await expect(legend).toContainText('Ordered After (right scale)');
    await expect(legend).toContainText('Response Rate (own scale)');

    // A fourth unit takes another scale of its own: nothing is unticked or held back (prototype v1.1).
    await card.getByTestId('compare-with-roi').click();
    await card.getByTestId('compare-with-messaged').click();
    await expect(card.getByTestId('compare-with-rate').locator('input')).toBeChecked();
    await expect(legend).toContainText('Overall ROI (own scale)');
    await expect(lines).toHaveCount(6);
});

test('Compare campaigns draws a picked Campaign on the figure, kept in the URL, and Clear takes it away', async ({ page }) => {
    await open(page, '/campaigns/performance/members-messaged');
    const card = page.getByTestId('measure-trend');
    const lines = card.locator('.trend-line');
    await expect(lines).toHaveCount(1);

    await card.getByTestId('compare').getByRole('button').click();
    const pop = page.getByTestId('compare-pop');
    const campaign = pop.getByTestId(`compare-c${seeded().campaignSent}`);
    await expect(campaign).toContainText('Win Back This Week');
    await campaign.click();

    await expect(card.getByTestId('compare')).toContainText('Compare campaigns (1)');
    await expect(page).toHaveURL(new RegExp(`with=c${seeded().campaignSent}`));
    await expect(lines).toHaveCount(2);
    await expect(card.getByTestId('trend-legend')).toContainText('Win Back This Week');

    // Four Campaigns at most, however many figures are ticked.
    await expect(pop.getByTestId('compare-count')).toHaveText('1 of 4 picked');

    await pop.getByTestId('compare-clear').click();
    await expect(lines).toHaveCount(1);
    await expect(page).not.toHaveURL(/with=/);
});

test('the breakdown has the prototype\'s tabs; Campaigns opens each one\'s page, and a rate gives each row its own', async ({ page }) => {
    await open(page, '/campaigns/performance/overall-roi');
    const breakdown = page.getByTestId('measure-breakdown');
    const tabs = breakdown.locator('.seg-switch button');
    await expect(tabs).toHaveText(['Campaigns', 'Campaign Type', 'Goals', 'Broadcast Channels']);

    // Campaigns: Win Back This Week and Welcome New Members, each with its own ROI over its Total Cost.
    await expect(breakdown.getByTestId(`breakdown-c${seeded().campaignSent}`)).toContainText('Win Back This Week');
    await expect(breakdown.getByTestId(`breakdown-a${seeded().automation}`)).toContainText('Welcome New Members');
    await expect(breakdown.locator('thead')).toContainText('Total Cost');

    await breakdown.getByRole('button', { name: 'Campaign Type' }).click();
    await expect(breakdown.getByTestId('breakdown-once')).toContainText('One-off');
    await expect(breakdown.getByTestId('breakdown-automation')).toContainText('Automation');

    await breakdown.getByRole('button', { name: 'Broadcast Channels' }).click();
    await expect(breakdown.getByTestId('breakdown-sms')).toContainText('SMS');
    await expect(breakdown.getByTestId('breakdown-automations')).toContainText('Automations');

    await breakdown.getByRole('button', { name: 'Campaigns' }).click();
    // A Campaign opens in the slide-in, as on every list.
    await breakdown.getByTestId(`breakdown-c${seeded().campaignSent}`).click();
    await expect(page).toHaveURL(new RegExp(`preview=campaign(:|%3A)${seeded().campaignSent}`));
});

test('Cost Breakdown opens Total Cost, whose breakdown starts with its kinds in their order', async ({ page }) => {
    await open(page, '/campaigns/performance');
    const channels = page.getByTestId('messaging-channels');
    await expect(channels.getByTestId('channel-sms')).toContainText('8');
    // The channels' own order until a figure is sorted; a channel it did not use goes last either way.
    await expect(channels.locator('tbody tr').first()).toContainText('WhatsApp');
    await channels.getByTestId('sort-messaged').click();
    await expect(channels.locator('tbody tr').first()).toContainText('SMS');
    await channels.getByTestId('sort-messaged').click();
    await expect(channels.locator('tbody tr').first()).toContainText('SMS');
    await expect(channels.locator('th[aria-sort="ascending"]')).toContainText('Messaged');

    // The average's line always crosses the plot, and its key is always there.
    const map = page.getByTestId('cost-sales');
    await expect(map.getByTestId('value-map-key')).toContainText('Overall ROI');
    await expect(map.getByTestId('value-map-ratio')).toBeVisible();

    await page.getByTestId('cost-breakdown').getByRole('link', { name: 'Cost Breakdown' }).click();
    await expect(page).toHaveURL(/\/campaigns\/performance\/total-cost$/);

    const breakdown = page.getByTestId('measure-breakdown');
    await expect(breakdown.locator('.seg-switch button')).toHaveText(['Cost Types', 'Broadcast Channels', 'Campaigns', 'Campaign Type']);
    await expect(breakdown.locator('tbody tr').first()).toContainText('Messaging');
});

test('a picked Campaign that sent on one day is a dot on a rate, which no line can draw', async ({ page }) => {
    await open(page, `/campaigns/performance/response-rate?with=c${seeded().campaignSent}`);
    const card = page.getByTestId('measure-trend');
    await expect(card.getByTestId('trend-legend')).toContainText('Win Back This Week');
    await expect(card.getByTestId('trend-lone').first()).toBeVisible();
});
