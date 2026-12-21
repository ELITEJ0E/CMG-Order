import { readFileSync } from 'node:fs';
import type { Page } from '@playwright/test';
import { expect, measure, open, protoUrl, repoPath, seeded, test } from '../fixtures';
import { CAMPAIGN_PROTOTYPE } from '../ui.config';

/**
 * Prototype parity: the same piece measured in the hi-fi prototype and in the app. The expected values are read from
 * the prototype as it renders, so a new hi-fi needs no edits here unless its markup moves; then these tests list
 * every piece the app has not caught up on.
 */

test.describe('the sidebar', () => {
    test.skip(({ isMobile }) => isMobile, 'on phones the rail is a slide-out sheet');

    test('matches the prototype: ground, rows and sub-rows', async ({ page, proto }) => {
        await proto.goto(protoUrl('loyalty-settings.html'));
        const ground = await measure(proto, 'body', ['background-color']);
        const row = await measure(proto, 'nav .item', ['color']);
        const sub = await measure(proto, 'nav .sub', ['color']);

        await open(page, '/loyalty');
        const rail = page.locator('[data-sidebar="sidebar"]').first();
        await expect(rail).toHaveCSS('background-color', ground['background-color']);
        await expect(rail.getByRole('button', { name: 'Members' })).toHaveCSS('color', row.color);
        await expect(rail.getByRole('link', { name: 'Loyalty Performance' })).toHaveCSS('color', sub.color);
    });

    test('names each page as the prototype does, in its group and order', async ({ page, proto }) => {
        /** Pages the prototype's sidebar does not have, and why. */
        const cdpOnly: Record<string, string[] | 'all'> = {
            Settings: ['Fake phone'], // dev only
        };

        const groupsOf = async (file: string): Promise<Record<string, string[]>> => {
            await proto.goto(file);

            return proto
                .locator('nav details.ngrp')
                .evaluateAll((groups) =>
                    Object.fromEntries(groups.map((group) => [group.querySelector('summary .lbl')!.textContent!.trim(), [...group.querySelectorAll('a.sub .lbl')].map((label) => label.textContent!.trim())])),
                );
        };

        // The Campaign module follows prototype v1.1 (K10), so its group is v1.1's.
        const prototype: Record<string, string[]> = { ...(await groupsOf(protoUrl('members.html'))), Campaigns: (await groupsOf(protoUrl('members.html', CAMPAIGN_PROTOTYPE))).Campaigns };

        await open(page, '/members');
        const rail = page.locator('[data-sidebar="sidebar"]').first();

        // One group is open at a time (v1.1 `oneGroup`): open each in turn and read its pages.
        const app: Record<string, string[]> = {};

        for (const button of await rail.locator('button[data-test^="rail-group-"]').all()) {
            if ((await button.getAttribute('aria-expanded')) !== 'true') {
                await button.click();
            }

            const pages = page.locator(`#${await button.getAttribute('aria-controls')}`).locator('a');
            await expect(pages.first()).toBeVisible();
            app[(await button.textContent())!.trim()] = (await pages.allTextContents()).map((label) => label.trim());
        }

        expect(Object.keys(app).length, 'groups in the rail').toBeGreaterThan(3);

        for (const [group, pages] of Object.entries(app)) {
            const allowed = cdpOnly[group] ?? [];

            if (allowed === 'all') {
                continue;
            }

            const known = pages.filter((label) => !allowed.includes(label));
            expect(Object.keys(prototype), 'a group the prototype has').toContain(group);
            expect(known.filter((label) => !prototype[group].includes(label)), `${group}: pages the prototype names otherwise`).toEqual([]);
            expect(known, `${group}: in the prototype's order`).toEqual(prototype[group].filter((label) => known.includes(label)));
        }
    });

    test('keeps one group open at a time, as v1.1 does (`oneGroup`)', async ({ page }) => {
        await open(page, '/members');
        const rail = page.locator('[data-sidebar="sidebar"]').first();
        const members = rail.locator('[data-test="rail-group-members"]');
        const loyalty = rail.locator('[data-test="rail-group-loyalty"]');
        const vouchers = rail.locator('[data-test="rail-group-vouchers"]');

        // The current page's group is open, and the others closed.
        await expect(members).toHaveAttribute('aria-expanded', 'true');
        await expect(rail.locator('button[data-test^="rail-group-"][aria-expanded="true"]')).toHaveCount(1);

        // Opening another closes the one that was open; closing it leaves none.
        await loyalty.click();
        await expect(loyalty).toHaveAttribute('aria-expanded', 'true');
        await expect(members).toHaveAttribute('aria-expanded', 'false');
        await loyalty.click();
        await expect(rail.locator('button[data-test^="rail-group-"][aria-expanded="true"]')).toHaveCount(0);

        // A page in another group: its group alone is open.
        await vouchers.click();
        await rail.locator('[data-test="rail-page-vouchers"]').click();
        await page.waitForURL('**/vouchers');
        await expect(vouchers).toHaveAttribute('aria-expanded', 'true');
        await expect(rail.locator('button[data-test^="rail-group-"][aria-expanded="true"]')).toHaveCount(1);
    });
});

/** The midfi names the shared @genie/ui reads, and the CDP's re-pointing of them in hifi.css (name → value). */
function midfiNames(): { read: string[]; repointed: Record<string, string> } {
    const midfi = [...readFileSync(repoPath('packages/ui/theme/midfi.tokens.css'), 'utf8').matchAll(/(--midfi-[\w-]+):/g)].map(([, name]) => name);
    const theme = readFileSync(repoPath('packages/ui/theme/theme.css'), 'utf8');
    const hifi = readFileSync(repoPath('apps/cdp/resources/css/hifi.css'), 'utf8');
    // The block that re-points them: from its comment to the end of its :root rule.
    const start = hifi.indexOf(':root {', hifi.indexOf('re-pointed to the tokens above'));
    const block = hifi.slice(start, hifi.indexOf('\n}', start));

    return {
        read: midfi.filter((name) => theme.includes(`var(${name})`)),
        repointed: Object.fromEntries([...block.matchAll(/(--midfi-[\w-]+):\s*([^;]+);/g)].map(([, name, value]) => [name, value.trim()])),
    };
}

/**
 * Midfi names the CDP leaves at their midfi value, reviewed or not yet (HITL 42). A name the shared theme starts
 * reading fails here until someone re-points it in hifi.css or adds it with a reason.
 */
const keptMidfi: Record<string, string> = {
    '--midfi-color-brand-tint': "the prototype's --brand-100 already; the design system has no brand tint (HITL 42)",
    '--midfi-color-text-on-brand': "white, as the prototype's buttons (HITL 42)",
    '--midfi-color-sparkle-default': 'the Genie mark only, a brand asset (HITL 42)',
    '--midfi-typography-font-family-base': 'Urbanist, as the prototype (HITL 42)',
    '--midfi-typography-letter-spacing-tight': "no design-system token; the prototype's titles vary (HITL 42)",
    '--midfi-typography-letter-spacing-figure': "no design-system token; the prototype's figures vary (HITL 42)",
    '--midfi-dimension-radius-xl': "16px, the prototype's modal; the design system has no modal radius (HITL 42)",
    '--midfi-dimension-spacing-12': 'no 48px step in the design system (HITL 42)',
    '--midfi-motion-fast': "100ms, the prototype's .1s; the design system has no motion (HITL 42)",
    '--midfi-motion-base': "120ms, the prototype's .12s (HITL 42)",
    '--midfi-motion-slow': "300ms, the prototype's .3s (HITL 42)",
    '--midfi-icon-size-sm': 'no icon sizes in the design system (HITL 42)',
    '--midfi-icon-size-md': 'no icon sizes in the design system (HITL 42)',
    '--midfi-icon-size-lg': 'no icon sizes in the design system (HITL 42)',
    '--midfi-icon-size-xl': 'no icon sizes in the design system (HITL 42)',
};

test('every midfi name the shared theme reads is re-pointed, or kept on purpose', () => {
    const { read, repointed } = midfiNames();
    expect(read.length, 'midfi names the shared theme reads').toBeGreaterThan(0);
    expect(read.filter((name) => !repointed[name] && !keptMidfi[name])).toEqual([]);
});

test('the re-pointing applies: each midfi name takes the value hifi.css gives it', async ({ page }) => {
    const { repointed } = midfiNames();
    await open(page, '/members');
    // Each value as the page has it, against hifi.css's expression worked out on a probe element. A dropped block
    // (an invalid selector, a stray comment closer) leaves the midfi values in place. A custom property keeps its
    // text, and a production build rewrites colours (`rgb(255 255 255 / 10%)` as `#ffffff1a`), so a colour is compared
    // by its channels, its alpha to one 8-bit step; anything else by its text.
    const stale = await page.evaluate((repointed) => {
        const root = getComputedStyle(document.documentElement);
        const probe = document.createElement('div');
        document.body.append(probe);
        const channels = (value: string): number[] | null => {
            if (!CSS.supports('color', value)) {
                return null;
            }

            probe.style.color = value;
            const parsed = getComputedStyle(probe).color.match(/^rgba?\(([\d.]+), ([\d.]+), ([\d.]+)(?:, ([\d.]+))?\)$/);

            return parsed ? [Number(parsed[1]), Number(parsed[2]), Number(parsed[3]), parsed[4] === undefined ? 1 : Number(parsed[4])] : null;
        };
        const same = (got: string, want: string): boolean => {
            const [a, b] = [channels(got), channels(want)];

            if (!a || !b) {
                return got === want;
            }

            return a.slice(0, 3).every((value, index) => Math.abs(value - b[index]) <= 0.5) && Math.abs(a[3] - b[3]) <= 1 / 255;
        };
        const wrong = Object.entries(repointed).flatMap(([name, expression]) => {
            probe.style.setProperty('--probe', expression);
            const want = getComputedStyle(probe).getPropertyValue('--probe').trim();
            const got = root.getPropertyValue(name).trim();

            return same(got, want) ? [] : [`${name}: ${got}, but hifi.css gives ${want}`];
        });
        probe.remove();

        return wrong;
    }, repointed);
    expect(stale).toEqual([]);
});

/** The shared pieces every page is made of: one entry per piece, not per page. */
const pieces = [
    {
        name: 'card',
        proto: ['loyalty-settings.html', '.card'],
        app: ['/loyalty', '.list-card'],
        props: ['border-top-left-radius', 'border-top-color', 'background-color'],
    },
    {
        name: 'text input',
        proto: ['edit-tier.html', '.inp'],
        app: ['/loyalty/edit/tiers', 'input.inp'],
        props: ['height', 'font-size', 'border-top-color', 'border-top-left-radius', 'padding-left'],
    },
    {
        name: 'field label',
        proto: ['edit-tier.html', '.fld-l'],
        app: ['/loyalty/edit/points', '.fld-l'],
        props: ['font-size', 'font-weight', 'color'],
    },
    {
        name: 'small secondary button',
        proto: ['loyalty-settings.html', '.btn.sec.sm'],
        app: ['/loyalty', '.page-btn--sec.page-btn--sm'],
        props: ['height', 'padding-left', 'border-top-left-radius', 'font-size', 'font-weight', 'background-color', 'border-top-color'],
    },
    {
        name: 'status chip',
        proto: ['loyalty-settings.html', '.chip.st-running'],
        app: ['/loyalty', '[data-test="loyalty-enabled"]'],
        props: ['height', 'padding-top', 'padding-left', 'border-top-left-radius', 'font-size', 'font-weight', 'background-color', 'color'],
    },
    {
        name: 'record title',
        proto: ['voucher.html', 'h1.pt'],
        app: ['/vouchers/{voucher}', '.page-head h1'],
        props: ['font-size', 'font-weight', 'color'],
    },
    {
        name: 'record head button',
        proto: ['voucher.html', '.hdr-acts .btn.sec'],
        app: ['/vouchers/{voucher}', '.page-head .page-btn--sec'],
        props: ['height', 'padding-left', 'font-size', 'font-weight', 'border-top-left-radius', 'background-color'],
    },
    {
        name: "a member's head button",
        proto: ['member.html', '.hdr-acts .btn'],
        app: ['/members/{member}', '[data-test="adjust-points"]'],
        props: ['height', 'padding-left', 'font-weight', 'border-top-left-radius', 'background-color'],
    },
    {
        name: "a list's first column",
        proto: ['vouchers.html', 'table.tl-t tbody td'],
        app: ['/vouchers', '[data-test="list-table"] tbody td'],
        props: ['font-weight', 'font-size', 'padding-left'],
    },
    {
        // An order's Other Orders: the seed's orders keep no lines, so Items (the same table) is not measured.
        name: "a table's head in a card",
        proto: ['transaction.html?ref=M0.22', 'table.oot thead th:nth-child(2)'],
        app: ['/transactions/{order}', '[data-test="others"] thead th:nth-child(2)'],
        props: ['height', 'padding-left', 'padding-right', 'font-size', 'font-weight', 'color'],
    },
    {
        name: "a table's row in a card",
        proto: ['transaction.html?ref=M0.22', 'table.oot tbody td:nth-child(2)'],
        app: ['/transactions/{order}', '[data-test="others"] tbody td:nth-child(2)'],
        props: ['height', 'padding-top', 'padding-left', 'padding-right', 'font-size', 'font-weight'],
    },
    {
        name: "a recency band's row",
        proto: ['recency-detail.html', 'table.bandtable tbody td:nth-child(3)'],
        app: ['/lifecycle/recency', '[data-test="bands"] tbody td:nth-child(3)'],
        props: ['padding-left', 'padding-right', 'font-size', 'font-weight'],
    },
    {
        name: "a side card's head",
        proto: ['loyalty-settings.html', '.lr-side .card-h'],
        app: ['/loyalty', '[data-test="members-see"] .panel-head'],
        props: ['padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'border-bottom-style', 'border-bottom-width'],
    },
    {
        name: "a side card's title",
        proto: ['loyalty-settings.html', '.lr-side .card-h h3'],
        app: ['/loyalty', '[data-test="members-see"] .midfi-panel-title'],
        props: ['font-size', 'font-weight'],
    },
    {
        name: "a side card's head with a caption",
        proto: ['builder.html', '.bld-sum .card-h'],
        app: ['/segments/create', '[data-test="summary"] .panel-head'],
        props: ['padding-top', 'padding-bottom', 'border-bottom-style'],
    },
    {
        name: "a side card's caption",
        proto: ['builder.html', '.bld-sum .card-cap'],
        app: ['/segments/create', '[data-test="summary"] .panel-desc'],
        props: ['margin-top', 'font-size', 'font-weight'],
    },
    {
        name: "a side card's body under a caption",
        proto: ['builder.html', '.bld-sum .card-b'],
        app: ['/segments/create', '[data-test="summary"] [data-panel-body]'],
        props: ['padding-top', 'padding-right', 'padding-bottom', 'padding-left'],
    },
    {
        name: 'the fields a switch opens',
        proto: ['loyalty-settings.html?edit=points', '.toggle-box-b'],
        app: ['/loyalty/edit/points', '.toggle-box-b'],
        props: ['background-color', 'padding-top', 'padding-left', 'row-gap'],
    },
    // A picked row's needs a Segment with figures, which the test seed has none of; its fill was measured by hand.
    {
        name: "Compare Segments' All Members row",
        proto: ['segments.html', '.ct-b'],
        app: ['/segments', '.cmp-tbl-base'],
        props: ['background-color', 'border-top-color', 'border-top-left-radius', 'min-height', 'margin-top'],
    },
    {
        name: "a card head's pick",
        proto: ['segments.html', '.cd-pick'],
        app: ['/segments', '[data-test="compare-segments"] .filter-pill'],
        props: ['height'],
    },
    {
        name: "a card head's pick label",
        proto: ['segments.html', '.cd-pick .cd-pk-k'],
        app: ['/segments', '[data-test="compare-segments"] .filter-pill-label'],
        props: ['font-size', 'font-weight', 'color'],
    },
    {
        name: "a histogram's key",
        proto: ['recency-detail.html', '#hist .lkey > span'],
        app: ['/lifecycle/recency', '[data-test="histogram"] .midfi-hist-key > span'],
        props: ['font-size', 'font-weight', 'color'],
    },
    {
        name: "a histogram key's swatch",
        proto: ['recency-detail.html', '#hist .lkey i'],
        app: ['/lifecycle/recency', '[data-test="histogram"] .midfi-hist-key i'],
        props: ['width', 'height', 'margin-right', 'border-top-left-radius'],
    },
    {
        name: "a histogram's reading rule",
        proto: ['recency-detail.html', '#hist .rd-rule-x'],
        app: ['/lifecycle/recency', '[data-test="histogram"] .midfi-hist-note'],
        props: ['font-size', 'color'],
    },
    {
        name: "a builder list card's head",
        proto: ['builder.html', '.card:has(#msearch) .card-h'],
        app: ['/segments/create', '[data-test="live-panel"] .panel-head'],
        props: ['padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'border-bottom-style', 'border-bottom-width'],
    },
    {
        name: "a builder list card's toolbar",
        proto: ['builder.html', '.card:has(#msearch) .ltool'],
        app: ['/segments/create', '[data-test="live-panel"] .wt-bar'],
        props: ['padding-top', 'padding-right', 'padding-bottom', 'padding-left'],
    },
    {
        name: "a builder list card's count",
        proto: ['builder.html', '#mc'],
        app: ['/segments/create', '[data-test="list-count"]'],
        props: ['font-size', 'font-weight', 'margin-right'],
    },
    {
        name: "a builder list card's first column head",
        proto: ['builder.html', '.card:has(#msearch) thead th'],
        app: ['/segments/create', '[data-test="live-panel"] thead th'],
        props: ['padding-left', 'height', 'font-size', 'font-weight'],
    },
    {
        name: "a trend card's key",
        proto: ['voucher.html', '.tt-leg > span'],
        app: ['/vouchers/{voucher}', '[data-test="voucher-trend"] .panel-head .trend-legend > span'],
        props: ['font-size', 'font-weight', 'column-gap'],
    },
    {
        name: "a trend card key's line",
        proto: ['voucher.html', '.tt-kl'],
        app: ['/vouchers/{voucher}', '[data-test="voucher-trend"] .trend-legend .trend-key'],
        props: ['width', 'height', 'border-top-left-radius'],
    },
    {
        name: "a trend tile's figure",
        proto: ['voucher.html', '.tt-v'],
        app: ['/vouchers/{voucher}', '[data-test="voucher-trend"] .trend-tile-num'],
        props: ['font-size', 'font-weight', 'line-height'],
    },
    {
        name: "a trend chart's axis label",
        proto: ['voucher.html', '#vchart text.ax'],
        app: ['/vouchers/{voucher}', '[data-test="voucher-trend"] .trend-xlab'],
        props: ['font-size', 'font-weight'],
    },
    {
        name: "a card's How to read button",
        proto: ['lifecycle.html', '.how-btn'],
        app: ['/lifecycle', '.how-btn'],
        props: ['width', 'height', 'color', 'border-top-left-radius'],
    },
] as const;

/**
 * Differences we chose, `piece/property` with the reason (as the Dashboard's deviations.md). Empty is the goal; an
 * entry here is a decision someone can find, not a test loosened in silence.
 */
const deviations: Record<string, string> = {
    'text input/font-size': "the prototype's 13.5px is off the design system's type scale (11 to 30); 13px until HITL 43",
    'small secondary button/font-size': "the prototype's 12.5px is off the design system's type scale; 12px until HITL 43",
    "a table's row in a card/font-size": "the prototype's 13.5px (inline on Other Orders) is off the design system's type scale; 13px until HITL 43",
    "a side card's title/font-size": "the prototype's 15.5px is off the design system's type scale; 15px until HITL 43",
    "a side card's caption/font-size": "the prototype's 12.5px is off the design system's type scale; 12px until HITL 43",
    "a guide's note number/background-color": "the prototype's rgb(238, 242, 255) is a one-off; the design system's info tint (--st-info-bg)",
};

for (const piece of pieces) {
    test(`${piece.name} matches the prototype`, async ({ page, proto }) => {
        await proto.goto(protoUrl(piece.proto[0]));
        const want = await measure(proto, piece.proto[1], piece.props);
        await open(page, piece.app[0].replace(/\{(\w+)\}/g, (_, kind: string) => seeded()[kind]));
        const got = await measure(page, piece.app[1], piece.props);

        for (const prop of piece.props) {
            if (!deviations[`${piece.name}/${prop}`]) {
                expect.soft(got[prop], `${piece.name} ${prop}`).toBe(want[prop]);
            }
        }
    });
}

/**
 * Where a list card's title sits from the card's top, and its tabs and table head from the bottom of its head: from
 * the head, so a count that wraps under the title on a phone, as a long one does on either side, moves both alike.
 */
async function listHead(page: Page, card: string, head: string, title: string, tabs: string, table: string): Promise<number[]> {
    return page.evaluate(
        ([card, head, title, tabs, table]) => {
            const top = (selector: string): number => document.querySelector(selector)!.getBoundingClientRect().top;
            const bottom = document.querySelector(head)!.getBoundingClientRect().bottom;

            return [top(title) - top(card), top(tabs) - bottom, top(table) - bottom].map(Math.round);
        },
        [card, head, title, tabs, table],
    );
}

/**
 * Each list's head against prototype v1.1, whose head holds the title, its buttons and the caption (F2). On a phone a
 * head's layout depends on how many buttons it holds, so each is measured against the v1.1 list with as many: All
 * Vouchers adds Voucher Settings (HITL 47) before Add Voucher, laid out as All Campaigns' Compare and Add Campaign;
 * All Campaigns holds Add Campaign alone (Compare waits for v1.2), as All Vouchers' head does. On a phone the table
 * head is not measured: v1.1's toolbar keeps its 320px search, its count and Edit Columns on one row and runs past the
 * card's edge (the count is cut off at 390), where ours puts the count and Edit Columns on a row under the search.
 */
for (const [list, app, desktop, phone] of [
    ['All Vouchers', '/vouchers', 'vouchers.html', 'campaigns.html'],
    ['All Campaigns', '/campaigns', 'campaigns.html', 'vouchers.html'],
] as const) {
    test(`${list}' title, tabs and table head sit where the prototype's do`, async ({ page, proto, isMobile }) => {
        await proto.goto(protoUrl(isMobile ? phone : desktop, CAMPAIGN_PROTOTYPE));
        const want = await listHead(proto, '.card', '.card > header', '.card > header h2', '.tl-vt', 'table.tl-t thead th');
        await open(page, app);
        const got = await listHead(page, '.list-card', '.list-card > .panel-head', '.list-card > .panel-head h2', '[role="tablist"]', '[data-test="list-table"] thead th');
        const measured = isMobile ? 2 : 3;
        expect(got.slice(0, measured)).toEqual(want.slice(0, measured));
    });
}

test("All Members' tabs and table head sit where the prototype's do", async ({ page, proto }) => {
    await proto.goto(protoUrl('members.html'));
    const want = await listHead(proto, '.card', '.mhead', '.mhead h2', '.tl-vt', 'table.tl-t thead th');
    await open(page, '/members');
    expect(await listHead(page, '.list-card', '.list-card > .panel-head', '.list-card > .panel-head h2', '[role="tablist"]', '[data-test="list-table"] thead th')).toEqual(want);
});

/**
 * A list's count, "Showing n of m", sits in its toolbar beside Edit Columns, not in its head (v1.1 `shell.js`
 * `moveCount`), and the list has Edit Columns where v1.1's has. All Members keeps its count in the head, as v1.1 does.
 * Import Members draws the same toolbar (`ListBar`) but has no imports in the test data, so it shows its empty card.
 */
for (const [list, proto, app] of [
    ['All Vouchers', 'vouchers.html', '/vouchers'],
    ['All Orders', 'transactions.html', '/transactions'],
    ['All Referrals', 'all-referrals.html', '/referrals/all'],
    ['All Campaigns', 'campaigns.html', '/campaigns'],
    ['All Automations', 'auto-campaigns.html', '/automations'],
    ['All Segments', 'all-segments.html', '/segments/library'],
    ['Points-to-voucher', 'rewards-catalogue.html', '/rewards'],
    ['Change Log', 'changelog.html', '/change-log'],
    ['WhatsApp Templates', 'whatsapp-templates.html', '/messaging/templates'],
] as const) {
    test(`${list}' count sits in its toolbar, as the prototype's`, async ({ page, proto: prototype }) => {
        await prototype.goto(protoUrl(proto, CAMPAIGN_PROTOTYPE));
        await expect(prototype.locator('.tl-bar .tl-count')).toContainText(/Showing [\d,]+ of/);
        await expect(prototype.locator('.tl-card > header .tl-count')).toHaveCount(0);

        await open(page, app);
        await expect(page.locator('.list-card .wt-bar [data-test="result-count"]')).toContainText(/Showing [\d,]+ of/);
        await expect(page.locator('.list-card > .panel-head [data-test="result-count"]')).toHaveCount(0);
        await expect(page.locator('.list-card .wt-bar [data-test="edit-columns"]')).toHaveCount(await prototype.locator('.tl-bar .tl-ecb').count());
    });
}

/**
 * At either width a list's toolbar keeps the search wide enough to read its words, and the count with the controls
 * beside it stays one group at the right, each control on one row with the others: on a phone the group goes under the
 * search rather than splitting.
 */
for (const [list, app] of [
    ['All Orders', '/transactions'],
    ['All Referrals', '/referrals/all'],
    ['All Vouchers', '/vouchers'],
    ['WhatsApp Templates', '/messaging/templates'],
] as const) {
    test(`${list}' toolbar keeps its search readable and its controls together at the right`, async ({ page }) => {
        await open(page, app);
        const bar = page.locator('.list-card .wt-bar');
        await expect(bar.locator('[data-test="result-count"]')).toContainText(/Showing [\d,]+ of/);

        const layout = await bar.evaluate((element) => {
            const box = (one: Element) => one.getBoundingClientRect();
            const right = box(element).right - parseFloat(getComputedStyle(element).paddingRight);
            const controls = [...element.querySelectorAll('.list-bar-ctrls > *')].map((one) => Math.round(box(one).top));

            return {
                search: Math.round(box(element.querySelector('.wt-search')!).width),
                groupRight: Math.round(right - box(element.querySelector('.wt-acts > :last-child')!).right),
                controlRows: new Set(controls).size,
            };
        });

        expect(layout.search).toBeGreaterThanOrEqual(240);
        expect(layout.groupRight).toBeLessThanOrEqual(1);
        expect(layout.controlRows).toBe(1);
    });
}

/**
 * A Member's header band (prototype v1.1 `member.html` `.ent-top`): white, edge to edge, a bottom border, the tabs its
 * last row, and as far above the figures as v1.1's.
 */
test("the member page's header is a white band closed by its tabs, as far above the figures as the prototype v1.1's", async ({ page, proto }) => {
    await proto.goto(protoUrl('member.html', CAMPAIGN_PROTOTYPE));
    const want = await proto.locator('.ent-top').evaluate((band) => ({
        gap: Math.round(band.nextElementSibling!.getBoundingClientRect().top - band.getBoundingClientRect().bottom),
        background: getComputedStyle(band).backgroundColor,
        border: getComputedStyle(band).borderBottomStyle,
        tabsLast: band.lastElementChild?.id === 'mtabs' || !!band.lastElementChild?.querySelector('#mtabs'),
    }));
    await open(page, `/members/${seeded().member}`);
    const band = page.getByTestId('record-band');
    const got = await band.evaluate((element) => ({
        gap: Math.round(element.nextElementSibling!.getBoundingClientRect().top - element.getBoundingClientRect().bottom),
        background: getComputedStyle(element).backgroundColor,
        border: getComputedStyle(element).borderBottomStyle,
        tabsLast: element.lastElementChild?.getAttribute('role') === 'tablist' || !!element.lastElementChild?.querySelector('[role="tablist"]'),
    }));

    expect(want.tabsLast).toBe(true);
    expect({ ...got, gap: undefined }).toEqual({ ...want, gap: undefined });
    expect(Math.abs(got.gap - want.gap)).toBeLessThanOrEqual(1);
    // The tabs straight after the links row; v1.1's are underline tabs, ours the design system's segmented tabs (K6a).
    expect(await page.locator('[role="tablist"]').evaluate((element) => element.previousElementSibling?.getAttribute('data-test'))).toBe('record-links');
});

/**
 * Identity colours (prototype v1.1 `shell.js` `idTile`, `entityLinks`): a record's tile and the links row's icons in its
 * own colour, Voucher and Automation no longer alike.
 */
test("a record's tile and its links row take v1.1's identity colours", async ({ page }) => {
    await open(page, `/vouchers/${seeded().voucher}`);
    const tile = page.locator('.record-head .id-tile').first();
    expect(await tile.evaluate((element) => [getComputedStyle(element).color, getComputedStyle(element).backgroundColor])).toEqual(['rgb(15, 118, 110)', 'rgb(230, 246, 244)']);

    await open(page, `/members/${seeded().member}`);
    const tier = page.getByTestId('member-tier-link').locator('svg');
    expect(await tier.evaluate((element) => getComputedStyle(element).color)).toBe('rgb(148, 98, 0)');

    await open(page, `/segments/${seeded().segment}`);
    expect(await page.locator('.record-head .id-tile').first().evaluate((element) => [getComputedStyle(element).color, getComputedStyle(element).backgroundColor])).toEqual([
        'rgb(162, 28, 175)',
        'rgb(251, 233, 244)',
    ]);
});

/** A full-page list's first column stays as the table scrolls sideways (v1.1 `tablefilter.js`, `.tl-t td:first-child`). */
test("a full-page list's first column stays put as the table scrolls sideways", async ({ page }) => {
    await open(page, '/transactions');
    const first = page.locator('[data-test="list-table"] tbody tr').first().locator('td').first();
    expect(await first.evaluate((element) => [getComputedStyle(element).position, getComputedStyle(element).left])).toEqual(['sticky', '0px']);
    const head = page.locator('[data-test="list-table"] thead th').first();
    expect(await head.evaluate((element) => getComputedStyle(element).position)).toBe('sticky');
});

/** A table's column heads as they read, without the sort arrows. */
const heads = (page: Page, table: string): Promise<string[]> =>
    page.locator(`${table} thead th`).evaluateAll((cells) => cells.filter((cell) => cell.getBoundingClientRect().width > 0).map((cell) => cell.textContent!.replace(/[↑↓↕]/g, '').trim()));

test("All Segments shows the prototype's columns, in its order: v1.1's, with Status after the Segment", async ({ page, proto }) => {
    await proto.goto(protoUrl('all-segments.html', CAMPAIGN_PROTOTYPE));
    const want = await heads(proto, 'table.tl-t');
    expect(want).toContain('Rule');
    await open(page, '/segments/library');
    expect(await heads(page, '[data-test="list-table"]')).toEqual(want);
    // Family is a quiet tag (v1.1 `tagChip`).
    await expect(page.getByTestId('list-table').locator('tbody tr').first().locator('.tchip')).toHaveCount(1);
});

test("Recency's histogram opens as the prototype's: on the usual gap, no y-axis, the legend under the bars", async ({ page, proto }) => {
    await proto.goto(protoUrl('recency-detail.html'));
    const title = await proto.locator('#histTitle').textContent();
    await open(page, '/lifecycle/recency');
    const card = page.locator('[data-slot="card"]').filter({ has: page.getByTestId('histogram') });

    await expect(card.locator('h2')).toHaveText(title!);
    // Unovis draws one axis group a side: the x's alone.
    await expect(card.locator('[data-test="histogram"] svg g[class*="axis"][class*="x"], [data-test="histogram"] svg .vis-axis-x')).not.toHaveCount(0);
    await expect(card.getByTestId('histogram').locator('svg text').filter({ hasText: /^\d[\d,]*$/ })).toHaveCount(0);
    const [bars, key] = await Promise.all([card.locator('svg').first().boundingBox(), card.locator('.midfi-hist-key').boundingBox()]);
    expect(key!.y).toBeGreaterThan(bars!.y + bars!.height - 1);
});

test("a trend card plots several figures, as the prototype's: one keyed in the title row with the period before, several keyed by their tiles", async ({ page }) => {
    await open(page, `/vouchers/${seeded().voucher}`);
    const card = page.getByTestId('voucher-trend');
    const lines = card.locator('.trend-line');

    await expect(lines).toHaveCount(1);
    await expect(card.locator('.panel-head .trend-legend')).toContainText('Vouchers Used');
    await card.getByTestId('tile-sales').click();
    await expect(lines).toHaveCount(2);
    await expect(card.getByTestId('tile-sales')).toHaveAttribute('aria-pressed', 'true');
    await expect(card.locator('.trend-legend')).toHaveCount(0);
    // A second unit reads on a right axis, in its line's colour.
    await expect(card.locator('.trend-ylab--right').first()).toBeVisible();
    // The last one stays on.
    await card.getByTestId('tile-sales').click();
    await card.getByTestId('tile-used').click();
    await expect(lines).toHaveCount(1);
    await expect(card.getByTestId('tile-used')).toHaveAttribute('aria-pressed', 'true');
});

test("Compare vouchers draws other Vouchers on the trend, as the prototype's: one figure, a line a pick, up to four (HITL 30)", async ({ page }) => {
    await open(page, `/vouchers/${seeded().voucher}`);
    const card = page.getByTestId('voucher-trend');
    const lines = card.locator('.trend-line');
    await card.getByTestId('tile-sales').click();
    await expect(lines).toHaveCount(2);

    await card.getByTestId('compare').getByRole('button').click();
    const pop = page.getByTestId('compare-pop');
    const choices = pop.getByRole('checkbox');
    await choices.first().click();
    await expect(card.getByTestId('compare')).toContainText('Compare vouchers (1)');
    // The figure ticked last stays, this Voucher's line and the picked one's, keyed over the chart.
    await expect(lines).toHaveCount(2);
    await expect(card.getByTestId('tile-sales')).toHaveAttribute('aria-pressed', 'true');
    await expect(card.getByTestId('tile-used')).toHaveAttribute('aria-pressed', 'false');
    await expect(card.locator('.trend-legend')).toContainText(await choices.first().locator('.filter-chkrow-text').innerText());
    await expect(page).toHaveURL(/with=\d+/);

    if ((await choices.count()) > 4) {
        for (const index of [1, 2, 3]) {
            await choices.nth(index).click();
        }

        await expect(pop.getByTestId('compare-count')).toHaveText('4 of 4 picked');
        await expect(choices.nth(4)).toBeDisabled();
        await expect(lines).toHaveCount(5);
    }

    await pop.getByTestId('compare-clear').click();
    await expect(lines).toHaveCount(1);
    await expect(page).not.toHaveURL(/with=/);
});

test.describe('How to read', () => {
    test.skip(({ isMobile }) => isMobile, 'below 1128px the guide slides over the page instead');

    test("a card's guide docks at the right as the prototype's: the pane narrows beside it, its head and body as its", async ({ page, proto }) => {
        const box = (target: Page, selector: string) =>
            target.locator(selector).first().evaluate((el) => {
                const r = el.getBoundingClientRect();

                return [r.left, r.top, r.width, r.height].map(Math.round);
            });
        await proto.goto(protoUrl('lifecycle.html'));
        await proto.locator('[onclick*="recencyGuide"]').first().click();
        await open(page, '/lifecycle');
        await page.getByTestId('how-to-read-recency').click();
        const guide = page.getByTestId('how-to-read');

        await expect(guide).toBeVisible();
        await expect(guide).toBeFocused();
        expect(await box(page, '[data-test="how-to-read"]')).toEqual(await box(proto, '.how-drawer'));
        expect(await box(page, '.tool-panel-head')).toEqual(await box(proto, '.how-drawer .notif-h'));
        // The page's pane ends where the prototype's work area does, once its margin has moved.
        const right = async (target: Page, selector: string) => (await box(target, selector)).reduce((end, value, index) => (index % 2 === 0 ? end + value : end), 0);
        const mainRight = await right(proto, '.main');
        await expect.poll(() => right(page, '[data-slot="sidebar-inset"]')).toBe(mainRight);

        for (const [name, app, prototype, props] of [
            ["a guide's title", '.tool-panel-title', '#how-h', ['font-size', 'font-weight', 'color']],
            ["a guide's body", '.how-body', '.how-body', ['padding-top', 'padding-left', 'padding-bottom', 'font-size', 'line-height']],
            ["a guide's heading", '.how-body h3', '.how-body h3', ['font-size', 'font-weight', 'margin-top', 'margin-bottom']],
            ["a guide's question", '.how-body .gq', '.how-body .gq', ['font-size', 'font-weight', 'margin-bottom']],
            ["a guide's note number", '.how-body .gn', '.how-body .gn', ['width', 'height', 'font-size', 'background-color', 'color']],
            ["a guide's Good chip", '.how-body .gchip--good', '.how-body .gchip.g', ['font-size', 'padding-left', 'background-color', 'color']],
            ["a guide's Watch chip", '.how-body .gchip--watch', '.how-body .gchip.w', ['background-color', 'color']],
        ] as const) {
            const want = await measure(proto, prototype, props);
            const got = await measure(page, app, props);

            for (const prop of props) {
                if (!deviations[`${name}/${prop}`]) {
                    expect.soft(got[prop], `${name} ${prop}`).toBe(want[prop]);
                }
            }
        }

        // Esc closes it, the pane widens again and the focus goes back to the (?).
        await page.keyboard.press('Escape');
        await expect(guide).toHaveCount(0);
        await expect(page.getByTestId('how-to-read-recency')).toBeFocused();
        await expect.poll(() => right(page, '[data-slot="sidebar-inset"]')).toBe(1440 - 8);
    });

    test("each card's (?) opens its own guide, and the Recency page's opens the same one as Member Trends' card", async ({ page }) => {
        await open(page, '/lifecycle');

        for (const [guide, title] of [
            ['acquisition', 'How to Read the Acquisition Funnel'],
            ['recency', 'How to Read the Recency Distribution'],
            ['cohorts', 'How to Read the Cohort Retention Analysis'],
        ] as const) {
            await page.getByTestId(`how-to-read-${guide}`).click();
            await expect(page.getByTestId('how-to-read').locator('h2')).toHaveText(title);
            await expect(page.getByTestId('how-to-read').getByTestId('guide-sketch')).toBeVisible();
        }

        // The (?) on a card that opens a page opens the guide, not the page.
        await expect(page).toHaveURL(/\/lifecycle$/);
        await page.getByTestId('how-to-read-close').click();
        await expect(page.getByTestId('how-to-read')).toHaveCount(0);

        await open(page, '/lifecycle/recency');
        await page.getByTestId('how-to-read-recency').click();
        await expect(page.getByTestId('how-to-read').locator('h2')).toHaveText('How to Read the Recency Distribution');
        await expect(page.getByTestId('how-to-read')).toContainText('Save their band as a Segment');
    });
});

/**
 * A date's shape, its digits and month name masked: "2 Nov 2026" and "28 Oct 2026" are both "D Mon YYYY", and a date in
 * the data's own year, written without it (v1.1 `dshort`), is "D Mon".
 */
const dateShape = (text: string): string | undefined =>
    text.match(/\b\d{1,2} [A-Z][a-z]{2}\b(?: \d{4}\b)?|\b[A-Z][a-z]{2} \d{1,2}\b(?:, \d{4}\b)?/)?.[0].replace(/\d+/g, (n) => (n.length === 4 ? 'YYYY' : 'D')).replace(/[A-Z][a-z]{2}/, 'Mon');

// The year aside: v1.1's All Orders draws its Date column with the year, though its `dshort` (Ivy, 28 Nov) and gap OR-10
// leave out the data's own year, which the CDP follows.
test('dates are written as the prototype writes them, day first', async ({ page, proto }) => {
    const dayFirst = (text: string): string | undefined => dateShape(text)?.replace(/,? YYYY$/, '');

    await proto.goto(protoUrl('transactions.html'));
    const want = dayFirst(await proto.locator('table tbody').innerText());
    expect(want).toBe('D Mon');

    await open(page, '/transactions');
    expect(dayFirst(await page.locator('[data-test="list-table"] tbody').innerText())).toBe(want);
});

test('All Members rows are never squeezed below the prototype', async ({ page, proto }) => {
    await proto.goto(protoUrl('members.html'));
    await proto.waitForLoadState('networkidle');
    const prototype = await proto.locator('table tbody tr').first().evaluate((row) => row.getBoundingClientRect().height);

    await open(page, '/members');
    const rows = await page.locator('[data-test="members-card"] tbody tr').evaluateAll((rows) => rows.map((row) => row.getBoundingClientRect().height));
    expect(rows.length).toBeGreaterThan(0);
    expect(Math.min(...rows)).toBeGreaterThanOrEqual(prototype - 0.5);
});

/** The prototype's list search (`tablefilter.js`) and ours. */
const protoSearch = 'input[type=search], .tl-search input, input[placeholder^="Search"]';
const appSearch = '[data-test="list-search"]';

/**
 * A search that finds nothing: one line in the table, the prototype's words and type (`.tl-empty`); and each tab counts
 * what it would show under the search, so All is "Showing n" (P5).
 */
for (const [list, proto, app, words] of [
    ['All Vouchers', 'vouchers.html', '/vouchers', 'No vouchers match this search or these filters.'],
    ['All Orders', 'transactions.html', '/transactions', 'No orders match this search or these filters.'],
    ['All Segments', 'all-segments.html', '/segments/library', 'No segments match this search or these filters.'],
] as const) {
    test(`${list}: a search that finds nothing is one line, as the prototype's`, async ({ page, proto: prototype }) => {
        const props = ['font-size', 'font-weight', 'color', 'padding-top', 'padding-left', 'text-align'];
        await prototype.goto(protoUrl(proto));
        await prototype.locator(protoSearch).first().fill('zzzzqq');
        await expect(prototype.locator('.tl-empty td')).toHaveText(words);
        const want = await measure(prototype, '.tl-empty td', props);

        await open(page, app);
        await page.locator(appSearch).first().fill('zzzzqq');
        const empty = page.getByTestId('list-empty');
        await expect(empty).toHaveText(words);
        const got = await measure(page, '[data-test="list-empty"]', props);

        for (const prop of props) {
            expect.soft(got[prop], `${list} ${prop}`).toBe(want[prop]);
        }

        // All counts what the search leaves: none.
        await expect(page.getByTestId('tab-all').locator('.list-tabs-n')).toHaveText('0');
    });
}

test("each tab counts what it would show under the search, so All is the list's Showing n", async ({ page }) => {
    await open(page, '/vouchers');
    const name = (await page.locator('[data-test="list-table"] tbody tr').first().locator('a').first().textContent())!.trim();
    await page.locator(appSearch).first().fill(name);
    await expect(page.getByTestId('result-count')).toContainText(/Showing \d+ of/);

    const shown = (await page.getByTestId('result-count').textContent())!.match(/Showing ([\d,]+)/)![1];
    await expect(page.getByTestId('tab-all').locator('.list-tabs-n')).toHaveText(shown);
});
