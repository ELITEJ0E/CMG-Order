import { dateText, rangeText } from '@genie/ui/lib/date-text';
import { parseIsoDate } from '@genie/ui/lib/period';
import { changeOf } from '@/change';
import type { Change } from '@/change';
import { __, formatDate, formatNumber, formatShare } from '@/i18n';
import { compareRange, comparisonLine, periodSearch } from '@/periodScope';
import type { AnalyticsPeriod, LifecycleStage, LifecycleStageRow, LifecycleTrends, MemberMeasure, Rhythm } from '@/types/cdp';

/** The pages' order: the stages a Visit starts, calm to alarming, then Members who never visited (slice 12). */
export const STAGES: LifecycleStage[] = ['active', 'lapsing', 'at_risk', 'dormant', 'never_visited'];

export const VISITED_STAGES: LifecycleStage[] = ['active', 'lapsing', 'at_risk', 'dormant'];

/** Each stage's colour, from app.css. */
export function stageColor(stage: LifecycleStage): string {
    return `var(--cdp-stage-${stage.replace('_', '-')})`;
}

/** The rule a stage is judged by (slice 8, D3). */
export function stageRule(stage: LifecycleStage): string {
    return {
        active: __('Quiet for up to 2 times their usual gap'),
        lapsing: __('Quiet for 2 to 3 times their usual gap'),
        at_risk: __('Quiet for 3 to 4 times their usual gap'),
        dormant: __('Quiet for more than 4 times their usual gap, or more than 180 days'),
        never_visited: __('Joined, with no Visit yet'),
    }[stage];
}

/**
 * The stage rule's numbers (dbt `shared/macros/lifecycle_stage.sql`), for the guides that explain it: a Member's
 * usual gap is the median days between their own days visited, 14 days until they have visited on two, held between
 * 7 and 45 days; the stages end at 2, 3 and 4 times it, and after 180 days quiet a Member is Dormant whatever the gap.
 */
export const STAGE_RULE = { multiples: [2, 3, 4], standIn: 14, minGap: 7, maxGap: 45, dormantAfter: 180 } as const;

/** The days quiet a visited stage covers for a Member whose usual gap is `gap` days, e.g. "15 to 21", "29+". */
export function stageDays(stage: LifecycleStage, gap: number): string {
    const [lapsing, atRisk, dormant] = STAGE_RULE.multiples.map((k) => Math.min(k * gap, STAGE_RULE.dormantAfter));

    return {
        active: __('Up to :days', { days: lapsing }),
        lapsing: __(':from to :to', { from: lapsing + 1, to: atRisk }),
        at_risk: __(':from to :to', { from: atRisk + 1, to: dormant }),
        dormant: __(':from+', { from: dormant + 1 }),
        never_visited: '',
    }[stage];
}

/** A visited stage's cadence, short (CDP hi-fi `lifecycle.html`, Recency Distribution). */
export function stageCadence(stage: LifecycleStage): string {
    return {
        active: __('Up to 2× usual gap'),
        lapsing: __('2× to 3× usual gap'),
        at_risk: __('3× to 4× usual gap'),
        dormant: __('Over 4× usual gap'),
        never_visited: __('No Visit yet'),
    }[stage];
}

export function rhythmLabel(rhythm: Rhythm): string {
    return {
        weekly: __('Weekly'),
        fortnightly: __('Fortnightly'),
        monthly: __('Monthly'),
        occasional: __('Occasional'),
        not_known_yet: __('Not known yet'),
    }[rhythm];
}

/**
 * Tiers are ordered, so they take the design system's sequential ramp of the first data colour (`--heat-*`, CDP hi-fi
 * `rewards.html`), lowest lightest, spread over its steps; the highest is the data colour itself.
 */
export function tierColor(index: number, count: number): string {
    const steps = ['var(--heat-3)', 'var(--heat-4)', 'var(--heat-5)', 'var(--data-1)'];

    return count <= 1 ? steps[3] : steps[Math.round((index / (count - 1)) * (steps.length - 1))];
}

/** A tier's swatch on Loyalty Rules and its editor, by its place in the ladder (prototype v1.1 `TIERCOL`): the first four tiers' colours, grey past them. */
export function tierSwatch(index: number): string {
    return index < 4 ? `var(--tier-${index + 1})` : 'var(--tier-other)';
}

/**
 * An analytics page's query: the period as its URL has it (`period`, `compare`, `align`) and the outlets picked, kept
 * as a card opens its figure page and back.
 */
export function analyticsQuery(period: Pick<AnalyticsPeriod, 'query'> | null | undefined, picked: string[] | null | undefined): string {
    return periodSearch(period?.query ?? {}, picked ? { outlets: picked.length === 0 ? ',' : picked.join(',') } : {});
}

/** A figure card (`KpiCard`) as a page lays it out: its module builds it, so a card reads the same wherever it shows. */
export type FigureCard = {
    key: string;
    label: string;
    tooltip?: string;
    value: string;
    basis?: string;
    change: Change | null;
    /** Beside the change: "vs prev 28 days". */
    against?: string;
    /** In the change's place when there is none: "in the chosen dates". */
    note?: string;
    spark?: (number | null)[];
    href: string;
};

export type MemberTrendCard = 'active' | 'active-rate' | 'new' | 'second-order' | 'lapsing' | 'total';

/** A stage's row; every stage has one, the fallback only satisfies the types. */
function stageRow(stages: LifecycleStageRow[], key: LifecycleStage): LifecycleStageRow {
    return stages.find((row) => row.key === key) ?? { key, members: 0, share: null, previous: null, trend: [] };
}

const rateOf = (part: number, whole: number | null): number | null => (whole ? part / whole : null);

/**
 * What a card says when the dates it is compared with are not all there (prototype v1.1 `period-copy.js` `noData`,
 * `partialData`): "No data for <their dates>" when they are all before the first order, "Data from <the first day>
 * only" when the first order falls in them. Null when there is a comparison to show. The dates in the pill's words
 * ("Sep", not Intl's "Sept"). Call during render, like __().
 */
export function noDataNote(period: AnalyticsPeriod): string | null {
    if (period.previous !== null) {
        return null;
    }

    return period.firstDay > period.compare.end
        ? __('No data for :dates', { dates: rangeText(compareRange(period)) })
        : __('Data from :day only', { day: dateText(parseIsoDate(period.firstDay) ?? new Date(NaN)) });
}

/**
 * Member Trends' figure cards (CDP hi-fi `cards-lifecycle.js`), Member Trends' own and Home's (`home.html`: one card,
 * one definition). The stocks are on the period's last day against the day before it; the flows, New Members and the
 * Second-Order Rate, need `trends`, and are left out without them. With outlets picked, the flows follow them, by where
 * each Member joined (HITL 16); the stocks are the brand's and say ", all outlets" (`kpiCaption('flow', {brand})`).
 * Every card keeps the pick as it opens its page. Call during render, like __().
 */
export function memberTrendCards(
    period: AnalyticsPeriod,
    stages: LifecycleStageRow[],
    trends: LifecycleTrends | null,
    outlets: string[] | null = null,
): Partial<Record<MemberTrendCard, FigureCard>> {
    const active = stageRow(stages, 'active');
    const lapsing = stageRow(stages, 'lapsing');
    const total = {
        now: stages.reduce((sum, row) => sum + row.members, 0),
        was: stages.some((row) => row.previous === null) ? null : stages.reduce((sum, row) => sum + (row.previous ?? 0), 0),
        trend: period.points.map((_, day) => stages.reduce((sum, row) => sum + (row.trend[day] ?? 0), 0)),
    };
    const brand = (against: string): string => (outlets ? __(':against, all outlets', { against }) : against);
    // With no period before, every card says why it has no change (v1.1 `kpiCaption('flow')`).
    const noData = noDataNote(period);
    const stocks = { against: brand(comparisonLine(period)), note: brand(noData ?? __('on :date', { date: formatDate(period.end) })) };
    const activeRate = rateOf(active.members, total.now);
    const share = (members: number) => formatShare(rateOf(members, total.now) ?? 0);
    // Each card opens its figure's page for the same dates and outlets (CDP hi-fi `lifecycle.html`).
    const page = (measure: MemberMeasure) => `/lifecycle/${measure}${analyticsQuery(period, outlets)}`;

    const cards: Partial<Record<MemberTrendCard, FigureCard>> = {
        active: {
            key: 'active',
            label: __('Active Members'),
            tooltip: __('Members quiet for no more than 2 times their own usual gap between Visits, on the last day of the period: :share of :total Members.', {
                share: share(active.members),
                total: formatNumber(total.now),
            }),
            value: formatNumber(active.members),
            change: changeOf(active.members, active.previous),
            ...stocks,
            spark: active.trend,
            href: page('active-members'),
        },
        'active-rate': {
            key: 'active-rate',
            label: __('Active Rate'),
            tooltip: __('Active Members (:active) as a share of Total Members (:total) on the last day of the period.', {
                active: formatNumber(active.members),
                total: formatNumber(total.now),
            }),
            value: activeRate === null ? '—' : formatShare(activeRate),
            change: changeOf(activeRate, active.previous === null ? null : rateOf(active.previous, total.was), { rate: true }),
            ...stocks,
            spark: active.trend.map((members, day) => rateOf(members, total.trend[day])),
            href: page('active-rate'),
        },
        lapsing: {
            key: 'lapsing',
            label: __('Lapsing'),
            tooltip: __('Members quiet for more than 2 and up to 3 times their own usual gap between Visits, on the last day of the period: :share of :total Members.', {
                share: share(lapsing.members),
                total: formatNumber(total.now),
            }),
            value: formatNumber(lapsing.members),
            change: changeOf(lapsing.members, lapsing.previous, { better: 'lower' }),
            ...stocks,
            spark: lapsing.trend,
            href: page('lapsing'),
        },
        total: {
            key: 'total',
            label: __('Total Members'),
            tooltip: __('Every Member who has joined, on the last day of the period: the four recency bands and those who never visited.'),
            value: formatNumber(total.now),
            change: changeOf(total.now, total.was),
            ...stocks,
            spark: total.trend,
            href: page('members-total'),
        },
    };

    if (trends) {
        const { newMembers, secondOrderRate } = trends;
        const flows = { against: comparisonLine(period), note: noData ?? __('in the chosen dates') };

        cards.new = {
            key: 'new',
            label: __('New Members'),
            tooltip: __('Members who joined in the period.'),
            value: `+${formatNumber(newMembers.now)}`,
            change: changeOf(newMembers.now, newMembers.was),
            ...flows,
            spark: newMembers.series,
            href: page('new-members'),
        };
        cards['second-order'] = {
            key: 'second-order',
            label: __('Second-Order Rate'),
            tooltip: __(
                'Of the :joined Members who joined in the 30 days before the period (so each has had 30 days), the share who placed a second order within 30 days of joining.',
                { joined: formatNumber(secondOrderRate.joined) },
            ),
            value: secondOrderRate.now === null ? '—' : formatShare(secondOrderRate.now),
            change: changeOf(secondOrderRate.now, secondOrderRate.was, { rate: true }),
            ...flows,
            spark: secondOrderRate.series,
            href: page('second-order-rate'),
        };
    }

    return cards;
}
