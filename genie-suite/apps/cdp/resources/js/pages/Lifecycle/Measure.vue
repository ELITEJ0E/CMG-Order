<script setup lang="ts">
import { computed, ref } from 'vue';
import { analyticsQuery, rhythmLabel } from '@/analytics';
import { changeOf } from '@/change';
import type { Better } from '@/change';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import OutletFilter from '@/components/analytics/OutletFilter.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import type { TrendLine } from '@/components/charts/TrendChart.vue';
import CompareToggles from '@/components/measure/CompareToggles.vue';
import { useCompareWith } from '@/components/measure/compareWith';
import MeasureBreakdownCard from '@/components/measure/MeasureBreakdownCard.vue';
import type { BreakdownRow, BreakdownTab } from '@/components/measure/MeasureBreakdownCard.vue';
import MeasureTrendCard from '@/components/measure/MeasureTrendCard.vue';
import { __, formatDate, formatNumber, formatPercent, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { joinSourceLabel } from '@/members';
import { comparisonColumnName, comparisonLegend, comparisonLine } from '@/periodScope';
import { salesChannelLabel, stageLabel } from '@/segments';
import { countAxis, intervalSteps, periodPoints, pointsLabel } from '@/trend';
import type { AnalyticsBase, JoinSource, LifecycleStage, MemberLine, MemberMeasure, MemberMeasureReading, MemberPart, MemberPartRow, OutletChoice, Rhythm } from '@/types/cdp';

/**
 * A Member Trends figure's page (CDP hi-fi v1.0 `members-total.html`, `new-members.html`, `active-members.html`,
 * `active-rate.html`, `second-order-rate.html`, `lapsing.html`, `came-back.html`, `went-quiet.html`; `shell.js`
 * `trendPage`; HITL 3 group A, A2), opened from its card: the figure day by day against the period before, beside the
 * lines Compare with sets by it, then its breakdown. New Members and the Second-Order Rate follow the outlets picked, by
 * where each Member joined (HITL 16); the other figures are the brand's, and keep the pick only for the way back.
 * Totals only, never a Member.
 */
const props = defineProps<
    AnalyticsBase & {
        measure: MemberMeasure;
        /** Its breakdown's tabs, in the prototype's order. */
        parts: MemberPart[];
        reading?: MemberMeasureReading;
        outletNames?: Record<string, string>;
        outlets?: OutletChoice;
        /** Whether the figure follows the outlets picked, and the page offers the Outlets filter. */
        followsOutlets: boolean;
        tierNames: Record<string, string>;
    }
>();

type Unit = 'count' | 'rate';

const UNITS: Record<Unit, { format: (value: number) => string; axis: (value: number) => string }> = {
    count: { format: formatNumber, axis: countAxis },
    rate: { format: formatShare, axis: formatPercent },
};

const LINES: Record<MemberLine, { label: string; unit: Unit }> = {
    total: { label: __('Total Members'), unit: 'count' },
    new: { label: __('New Members'), unit: 'count' },
    active: { label: __('Active Members'), unit: 'count' },
    lapsing: { label: __('Lapsing'), unit: 'count' },
    activeRate: { label: __('Active Rate'), unit: 'rate' },
    cameBack: { label: __('Came Back'), unit: 'count' },
    wentQuiet: { label: __('Went Quiet'), unit: 'count' },
    cameBackRate: { label: __('Came Back Rate'), unit: 'rate' },
    wentQuietRate: { label: __('Went Quiet Rate'), unit: 'rate' },
    secondOrderRate: { label: __('Second-Order Rate'), unit: 'rate' },
    // The Members the rate judges: those who joined 30 days before.
    cohort: { label: __('New Members'), unit: 'count' },
    orderedAgain: { label: __('Ordered Again'), unit: 'count' },
    average: { label: __('Average of Last 12 Cohorts'), unit: 'rate' },
};

type Definition = {
    line: MemberLine;
    better: Better;
    /** Lines Compare with sets beside it; `left` shares the figure's axis, the rest their unit's scale. */
    compares: { line: MemberLine; left?: boolean }[];
    /** A rate's or a weighted count's breakdown (`k2`): what each part is over. */
    weight?: string;
};

const MEASURES: Record<MemberMeasure, Definition> = {
    'members-total': { line: 'total', better: 'higher', compares: [{ line: 'new' }, { line: 'active', left: true }] },
    'new-members': { line: 'new', better: 'higher', compares: [{ line: 'secondOrderRate' }, { line: 'orderedAgain', left: true }] },
    'active-members': {
        line: 'active',
        better: 'higher',
        compares: [{ line: 'activeRate' }, { line: 'new' }, { line: 'cameBack' }, { line: 'wentQuiet' }],
        weight: __('Total Members'),
    },
    'active-rate': { line: 'activeRate', better: 'higher', compares: [{ line: 'active' }, { line: 'total' }], weight: __('Total Members') },
    'second-order-rate': {
        line: 'secondOrderRate',
        better: 'higher',
        compares: [{ line: 'cohort' }, { line: 'orderedAgain' }, { line: 'average', left: true }],
        weight: __('New Members'),
    },
    lapsing: { line: 'lapsing', better: 'lower', compares: [{ line: 'wentQuiet' }, { line: 'cameBack' }] },
    'came-back': { line: 'cameBack', better: 'higher', compares: [{ line: 'wentQuiet', left: true }, { line: 'new', left: true }, { line: 'cameBackRate' }] },
    'went-quiet': { line: 'wentQuiet', better: 'lower', compares: [{ line: 'cameBack', left: true }, { line: 'new', left: true }, { line: 'wentQuietRate' }] },
};

/** Each tab's name and its rows' column; a set with its own order is fixed, Movement a bridge, outlets and channels open. */
const PARTS: Record<MemberPart, { tab: string; column: string; fixed?: boolean; move?: boolean; open?: boolean }> = {
    tier: { tab: __('Tiers'), column: __('Tier'), fixed: true },
    stage: { tab: __('Recency Stages'), column: __('Recency Stage'), fixed: true },
    joinSource: { tab: __('Joined Through'), column: __('Joined Through') },
    outlet: { tab: __('Outlets'), column: __('Outlet'), open: true },
    firstChannel: { tab: __('First Order Channels'), column: __('First Order Channel'), open: true },
    channel: { tab: __('Preferred Order Channels'), column: __('Preferred Order Channel') },
    rhythm: { tab: __('Rhythms'), column: __('Rhythm'), fixed: true },
    movement: { tab: __('Movement'), column: __('Move'), move: true },
    from: { tab: __('Came Back From'), column: __('Stage They Came Back From'), fixed: true },
    to: { tab: __('Went To'), column: __('Stage They Went To'), fixed: true },
};

const definition = computed(() => MEASURES[props.measure]);
const unit = computed(() => LINES[definition.value.line].unit);
const label = computed(() => LINES[definition.value.line].label);
const isRate = computed(() => unit.value === 'rate');
const stock = computed(() => ['members-total', 'active-members', 'active-rate', 'lapsing'].includes(props.measure));
const query = computed(() => analyticsQuery(props.period, props.outlets?.picked));

// ---- The trend: the figure and its change, then the line against the period before.

const figure = computed(() => {
    const now = props.reading?.now ?? null;

    return now === null ? '—' : UNITS[unit.value].format(now);
});

const change = computed(() => changeOf(props.reading?.now ?? null, props.reading?.before ?? null, { better: definition.value.better, rate: isRate.value }));

/** A stock against the day before the period, as its card; a flow against the period before. */
const against = computed(() => (props.period ? comparisonLine(props.period) : undefined));

/**
 * With no change: a stock's day, or the chosen dates. A Second-Order Rate with nobody to judge says so, the chart still
 * drawn with the period before and the lines beside it (`convTrend`).
 */
const note = computed(() => {
    if (props.measure === 'second-order-rate' && props.reading?.now === null) {
        return __('nobody joined 30 days before these dates');
    }

    return stock.value && props.period ? __('on :date', { date: formatDate(props.period.end) }) : __('in the chosen dates');
});

// ---- Compare with: the lines it can be set beside, each in its own colour slot.

const { ticked, tick, figureColor } = useCompareWith<MemberLine>();

const options = computed(() => definition.value.compares.map((compare) => ({ key: compare.line, label: LINES[compare.line].label, color: figureColor(compare.line) })));

const lines = computed<TrendLine[]>(() => {
    const reading = props.reading;

    if (!reading) {
        return [];
    }

    const own = definition.value.line;

    // A line beside the figure shares its axis (`left`) or takes its unit's scale.
    return [
        { key: own, label: label.value, color: 'var(--series-1)', values: reading.series[own] ?? [], previous: reading.previous ?? undefined, format: UNITS[unit.value].format, scale: 'figure' },
        ...definition.value.compares
            .filter((compare) => ticked.value.includes(compare.line))
            .map((compare) => ({
                key: compare.line,
                label: LINES[compare.line].label,
                color: figureColor(compare.line),
                values: reading.series[compare.line] ?? [],
                format: UNITS[LINES[compare.line].unit].format,
                scale: compare.left ? 'figure' : LINES[compare.line].unit,
                axis: UNITS[LINES[compare.line].unit].axis,
            })),
    ];
});

// ---- The breakdown: a tab a part.

const part = ref<MemberPart>(props.parts[0]);
const tabs = computed<BreakdownTab<MemberPart>[]>(() => props.parts.map((value) => ({ value, label: PARTS[value].tab, fixed: PARTS[value].fixed, move: PARTS[value].move })));

function nameOf(key: string): string {
    switch (part.value) {
        case 'tier':
            return props.tierNames[key] ?? (key || __('No tier'));
        case 'stage':
        case 'from':
        case 'to':
            return stageLabel(key as LifecycleStage);
        case 'rhythm':
            return rhythmLabel(key as Rhythm);
        case 'joinSource':
            return key === '' ? __('Not known') : joinSourceLabel(key as JoinSource);
        case 'outlet':
            return key === '' ? __('Not known') : (props.outletNames?.[key] ?? key);
        case 'firstChannel':
            return key === '' ? __('No order yet') : salesChannelLabel(key);
        case 'channel':
            return key === '' ? __('No orders in the last year') : salesChannelLabel(key);
        case 'movement':
            return key;
    }
}

/** Active Members' Movement: the bridge's rows, each move opening its own page. */
const MOVES: Record<string, { name: string; sign: -1 | 0 | 1; better?: Better; page?: MemberMeasure; base?: string }> = {
    start: { name: __('Active Members at the start'), sign: 0 },
    new: { name: __('New Members'), sign: 1, page: 'new-members' },
    first: { name: __('First Order'), sign: 1 },
    back: { name: __('Came Back'), sign: 1, page: 'came-back', base: __(':share of quiet members') },
    quiet: { name: __('Went Quiet'), sign: -1, better: 'lower', page: 'went-quiet', base: __(':share of active members') },
    end: { name: __('Active Members at the end'), sign: 0 },
};

function moveRow(row: MemberPartRow): BreakdownRow {
    const move = MOVES[row.key];

    return {
        key: row.key,
        name: move.name,
        href: move.page ? `/lifecycle/${move.page}${query.value}` : null,
        value: row.now,
        previous: row.before,
        sign: move.sign,
        better: move.better,
        note: move.base && row.base ? move.base.replace(':share', formatShare((row.now ?? 0) / row.base)) : undefined,
    };
}

const rows = computed<BreakdownRow[]>(() =>
    (props.reading?.breakdown[part.value] ?? []).flatMap((row): BreakdownRow[] => {
        if (part.value === 'movement') {
            return [moveRow(row)];
        }

        // An open set lists the parts with Members in either period; a fixed one lists them all.
        if (!PARTS[part.value].fixed && !row.now && !row.before && !row.weight) {
            return [];
        }

        return [{ key: row.key, name: nameOf(row.key), value: row.now, previous: row.before, weight: row.weight }];
    }),
);
</script>

<template>
    <CdpLayout :title="label" :back-href="`/lifecycle${query}`">
        <AnalyticsEmpty v-if="unavailable || !period || !asOf || !firstOrderOn || !reading" :unavailable="unavailable" />

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare>
                <OutletFilter v-if="followsOutlets && outlets" :choice="outlets" />
            </PeriodPicker>

            <MeasureTrendCard
                :previous-label="comparisonLegend(period)"
                :measure="label"
                :figure="figure"
                :change="change"
                :against="against"
                :note="note"
                :points="periodPoints(period)"
                :label-steps="intervalSteps(period.interval)"
                :lines="lines"
                :axis-label="UNITS[unit].axis"
                :label="pointsLabel(label, period.interval)"
            >
                <template #compare>
                    <CompareToggles :model-value="ticked" :options="options" @update:model-value="tick" />
                </template>
            </MeasureTrendCard>

            <MeasureBreakdownCard
                v-model:tab="part"
                :previous-column="comparisonColumnName(period)"
                :measure="label"
                :tabs="tabs"
                :column="PARTS[part].column"
                :noun="PARTS[part].tab"
                :rows="rows"
                :format="part === 'movement' ? formatNumber : UNITS[unit].format"
                :better="definition.better"
                :rate="isRate && part !== 'movement'"
                :weight="definition.weight ? { label: definition.weight, format: formatNumber } : null"
                :compared="reading.before !== null"
                :open="PARTS[part].open"
            />
        </template>
    </CdpLayout>
</template>
