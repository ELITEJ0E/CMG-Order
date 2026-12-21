import { analyticsQuery } from '@/analytics';
import type { FigureCard } from '@/analytics';
import { changeOf } from '@/change';
import type { Better } from '@/change';
import { __, formatDecimal, formatMoney, formatMoneyCompact, formatNumber, formatPercent, formatShare } from '@/i18n';
import { orderTypeLabel } from '@/members';
import { comparisonLine } from '@/periodScope';
import { salesChannelLabel } from '@/segments';
import { countAxis } from '@/trend';
import type { AnalyticsPeriod, ContributionFigures, ContributionMeasure, ContributionPart, OrderSplit } from '@/types/cdp';

/**
 * Member Contribution's figures (CDP hi-fi v1.0 `contrib.js` `FIG`; HITL 3 group A, A3), each worked out from a day's
 * or a part's orders and Gross Sales, so the cards, the trends and the breakdowns cannot disagree. Call these during
 * render, like __().
 */
export type ContributionFigure = 'share' | 'memberSales' | 'guestSales' | 'allSales' | 'memberOrders' | 'guestOrders' | 'allOrders' | 'memberAov' | 'guestAov';

export type FigureUnit = 'rate' | 'money' | 'count';

export const UNITS: Record<FigureUnit, { format: (value: number) => string; axis: (value: number) => string }> = {
    rate: { format: formatShare, axis: formatPercent },
    money: { format: (sen) => formatMoney(sen, 'MYR'), axis: (sen) => formatMoneyCompact(sen, 'MYR') },
    count: { format: formatNumber, axis: countAxis },
};

const guestOrders = (split: OrderSplit): number => split.orders - split.memberOrders;
const guestSales = (split: OrderSplit): number => split.sales - split.memberSales;

export function figures(): Record<ContributionFigure, { label: string; tooltip: string; unit: FigureUnit; of: (split: OrderSplit) => number | null }> {
    return {
        share: {
            label: __('Member Share of Sales'),
            tooltip: __('Gross Sales of orders that carried a Member, as a share of all Gross Sales.'),
            unit: 'rate',
            of: (split) => (split.sales === 0 ? null : split.memberSales / split.sales),
        },
        memberSales: { label: __('Member Sales'), tooltip: __('Gross Sales of orders that carried a Member.'), unit: 'money', of: (split) => split.memberSales },
        guestSales: { label: __('Guest Sales'), tooltip: __('Gross Sales of orders with no Member on them.'), unit: 'money', of: guestSales },
        allSales: { label: __('All Sales'), tooltip: __('Gross Sales of every order, guests included.'), unit: 'money', of: (split) => split.sales },
        memberOrders: { label: __('Member Orders'), tooltip: __('Orders that carried a Member.'), unit: 'count', of: (split) => split.memberOrders },
        guestOrders: { label: __('Guest Orders'), tooltip: __('Orders with no Member on them.'), unit: 'count', of: guestOrders },
        allOrders: { label: __('Total Orders'), tooltip: __('Every order, guests included.'), unit: 'count', of: (split) => split.orders },
        memberAov: {
            label: __('Member AOV'),
            tooltip: __('Average Gross Sales of an order that carried a Member, before discounts.'),
            unit: 'money',
            of: (split) => (split.memberOrders === 0 ? null : split.memberSales / split.memberOrders),
        },
        guestAov: {
            label: __('Guest AOV'),
            tooltip: __('Average Gross Sales of an order with no Member on it, before discounts.'),
            unit: 'money',
            of: (split) => (guestOrders(split) === 0 ? null : guestSales(split) / guestOrders(split)),
        },
    };
}

/** Member AOV over Guest AOV, less one: 0.12 is Members spending 12% more an order. Null without both. */
export function upliftOf(split: OrderSplit): number | null {
    const all = figures();
    const member = all.memberAov.of(split);
    const guest = all.guestAov.of(split);

    return member === null || guest === null || guest === 0 ? null : member / guest - 1;
}

/** Member AOV's card line: "12.5% above Guest AOV" (`cards-contribution.js` `lift`). */
export function upliftLine(split: OrderSplit): string | undefined {
    const uplift = upliftOf(split);

    if (uplift === null) {
        return undefined;
    }

    if (Math.abs(uplift) < 0.0005) {
        return __('Same as Guest AOV');
    }

    const share = formatShare(Math.abs(uplift));

    return uplift > 0 ? __(':share above Guest AOV', { share }) : __(':share below Guest AOV', { share });
}

/** An uplift as the tables print it, signed: "+12.5%", "−3.0%". */
export function formatUplift(uplift: number): string {
    return `${uplift > 0 ? '+' : uplift < 0 ? '−' : ''}${formatShare(Math.abs(uplift))}`;
}

/** A change in points between two ratios, signed: "+1.2 pts", "0 pts" under 0.05 (percentage points, as the prototype's `contribution.html`). */
export function formatPoints(now: number, was: number): string {
    const points = (now - was) * 100;

    return Math.abs(points) < 0.05 ? `${formatDecimal(0)} pts` : `${points > 0 ? '+' : '−'}${formatDecimal(Math.abs(points))} pts`;
}

/** A figure page: its figure, which way is good, the lines Compare with sets beside it, its tabs, and a rate's weight. */
export type MeasureDefinition = {
    figure: ContributionFigure;
    better: Better;
    /** `left` shares the figure's axis; the rest take their unit's own. */
    compares: { figure: ContributionFigure; left?: boolean }[];
    parts: ContributionPart[];
    /** A share or an average (`k2`): what each part's figure is over. */
    weight?: ContributionFigure;
    /** The page it goes back to, when not Member Contribution. */
    back?: string;
};

/** The figure pages, as `member-share.html`, `member-sales.html`, `guest-sales.html` and `member-aov.html` set them. */
export const MEASURES: Record<ContributionMeasure, MeasureDefinition> = {
    'member-share': { figure: 'share', better: 'higher', compares: [], parts: ['channel', 'outlet', 'orderType'], weight: 'allSales' },
    'member-sales': {
        figure: 'memberSales',
        better: 'higher',
        compares: [{ figure: 'guestSales', left: true }, { figure: 'allSales', left: true }, { figure: 'memberOrders' }, { figure: 'memberAov' }],
        parts: ['channel', 'outlet', 'orderType', 'tier'],
    },
    'guest-sales': {
        figure: 'guestSales',
        better: 'higher',
        compares: [{ figure: 'memberSales', left: true }, { figure: 'allSales', left: true }],
        parts: ['channel', 'outlet', 'orderType'],
    },
    'member-aov': { figure: 'memberAov', better: 'higher', compares: [{ figure: 'guestAov', left: true }], parts: ['channel', 'outlet', 'orderType', 'tier'], weight: 'memberOrders' },
    // Ordering Habits' (`member-orders.html`), back to it.
    'member-orders': {
        figure: 'memberOrders',
        better: 'higher',
        compares: [
            { figure: 'guestOrders', left: true },
            { figure: 'allOrders', left: true },
        ],
        parts: ['channel', 'outlet', 'orderType', 'tier'],
        back: '/orders/habits',
    },
};

/** Which figure page a card opens. */
export const FIGURE_PAGES: Partial<Record<ContributionFigure, ContributionMeasure>> = {
    share: 'member-share',
    memberSales: 'member-sales',
    guestSales: 'guest-sales',
    memberAov: 'member-aov',
};

/**
 * A card of the figures Member Contribution's cards show (`share`, `memberSales`, `guestSales`, `memberAov`), at the
 * outlets picked: Member Contribution's own and Home's Member Share of Sales (`home.html`: one card, one definition).
 * Call during render, like __().
 */
export function contributionCard(key: ContributionFigure, reading: ContributionFigures, period: AnalyticsPeriod, picked: string[] | null | undefined): FigureCard {
    const figure = figures()[key];
    const now = figure.of(reading.now);

    return {
        key,
        label: figure.label,
        tooltip: figure.tooltip,
        value: now === null ? '—' : UNITS[figure.unit].format(now),
        change: changeOf(now, reading.before ? figure.of(reading.before) : null, { rate: figure.unit === 'rate' }),
        against: comparisonLine(period),
        note: __('in the chosen dates'),
        spark: reading.series.map((point) => figure.of(point)),
        basis: key === 'memberAov' ? upliftLine(reading.now) : undefined,
        href: `/orders/contribution/${FIGURE_PAGES[key]}${analyticsQuery(period, picked)}`,
    };
}

/** Each tab's name, its rows' column, and whether it is an open set (six rows, then Show All) or a fixed one. */
export function partLabels(): Record<ContributionPart, { tab: string; column: string; open?: boolean; fixed?: boolean }> {
    return {
        channel: { tab: __('Order Channels'), column: __('Order Channel') },
        outlet: { tab: __('Outlets'), column: __('Outlet'), open: true },
        orderType: { tab: __('Order Types'), column: __('Order Type') },
        tier: { tab: __('Tiers'), column: __('Tier'), fixed: true },
    };
}

/** A part's name: an outlet by the POS's name (its code until it sends one), a channel or order type by the CDP's. */
export function partName(part: ContributionPart, key: string, names: { outlets?: Record<string, string>; tiers?: Record<string, string> }): string {
    switch (part) {
        case 'outlet':
            return key === '' ? __('Not known') : (names.outlets?.[key] ?? key);
        case 'channel':
            return key === '' ? __('Not known') : salesChannelLabel(key);
        case 'orderType':
            return key === '' ? __('Not known') : orderTypeLabel(key);
        case 'tier':
            return key === '' ? __('No tier') : (names.tiers?.[key] ?? key);
    }
}
