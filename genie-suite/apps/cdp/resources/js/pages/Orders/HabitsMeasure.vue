<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { changeOf } from '@/change';
import type { Better } from '@/change';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import type { TrendLine } from '@/components/charts/TrendChart.vue';
import CompareToggles from '@/components/measure/CompareToggles.vue';
import { useCompareWith } from '@/components/measure/compareWith';
import MeasureBreakdownCard from '@/components/measure/MeasureBreakdownCard.vue';
import type { BreakdownRow, BreakdownTab } from '@/components/measure/MeasureBreakdownCard.vue';
import MeasureTrendCard from '@/components/measure/MeasureTrendCard.vue';
import { __, formatDecimal, formatFixed, formatNumber, formatPercent, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { comparisonColumnName, comparisonLegend, comparisonLine } from '@/periodScope';
import { salesChannelLabel } from '@/segments';
import { countAxis, intervalSteps, periodPoints, pointsLabel } from '@/trend';
import type { AnalyticsBase, HabitsLine, HabitsMeasure, HabitsMeasureReading, HabitsPart } from '@/types/cdp';

/**
 * An Ordering Habits figure's page (CDP hi-fi v1.0 `orders-per-member.html`, `visit-cadence.html`, `repeat-rate.html`;
 * `shell.js` `trendPage`; HITL 3 group A, A4), opened from its card: the figure point by point against the period
 * before, beside the lines Compare with sets by it, then each part's own figure over its weight. Brand-wide, over every
 * Member who ordered, so it has no Outlets filter. Member Orders has Member Contribution's page. Totals only.
 */
const props = defineProps<
    AnalyticsBase & {
        measure: HabitsMeasure;
        /** Its breakdown's tabs, in the prototype's order. */
        parts: HabitsPart[];
        reading?: HabitsMeasureReading;
        tierNames: Record<string, string>;
    }
>();

type Unit = 'count' | 'rate' | 'decimal' | 'days';

/** "1 day", "12 days", "4.5 days": a median of an even count falls between two gaps. */
function days(value: number): string {
    return value === 1 ? __('1 day') : __(':count days', { count: Number.isInteger(value) ? formatNumber(value) : formatDecimal(value, 1) });
}

const UNITS: Record<Unit, { format: (value: number) => string; axis: (value: number) => string }> = {
    count: { format: formatNumber, axis: countAxis },
    rate: { format: formatShare, axis: formatPercent },
    // Orders per Member to two places, as v1.1's `toFixed(2)` ("3.70").
    decimal: { format: (value) => formatFixed(value, 2), axis: (value) => formatDecimal(value, 1) },
    // The axis carries the unit (v1.1 `visit-cadence.html` `fmtY`): "0d", "5d", "10d".
    days: { format: days, axis: (value) => __(':countd', { count: formatNumber(value) }) },
};

const LINES: Record<HabitsLine, { label: string; unit: Unit }> = {
    ordersPerMember: { label: __('Orders per Member'), unit: 'decimal' },
    memberOrders: { label: __('Member Orders'), unit: 'count' },
    uniqueMembers: { label: __('Unique Members'), unit: 'count' },
    repeatRate: { label: __('Repeat Rate'), unit: 'rate' },
    repeatMembers: { label: __('Repeat Members'), unit: 'count' },
    cadence: { label: __('Median Visit Cadence'), unit: 'days' },
};

type Definition = {
    line: HabitsLine;
    better: Better;
    /** Lines Compare with sets beside it, each on its unit's own scale. */
    compares: HabitsLine[];
    /** What each part's figure is over. */
    weight: string;
};

const MEASURES: Record<HabitsMeasure, Definition> = {
    'orders-per-member': { line: 'ordersPerMember', better: 'higher', compares: ['memberOrders', 'uniqueMembers'], weight: __('Unique Members') },
    'visit-cadence': { line: 'cadence', better: 'lower', compares: [], weight: __('Repeat Orders') },
    'repeat-rate': { line: 'repeatRate', better: 'higher', compares: ['repeatMembers', 'uniqueMembers'], weight: __('Unique Members') },
};

const PARTS: Record<HabitsPart, { tab: string; column: string; fixed?: boolean }> = {
    tier: { tab: __('Tiers'), column: __('Tier'), fixed: true },
    channel: { tab: __('Preferred Order Channels'), column: __('Preferred Order Channel') },
};

const definition = computed(() => MEASURES[props.measure]);
const unit = computed(() => LINES[definition.value.line].unit);
const label = computed(() => LINES[definition.value.line].label);
const isRate = computed(() => unit.value === 'rate');

/** Back to Ordering Habits with its dates and outlets, which this page keeps in its address and does not read. */
const back = computed(() => {
    const url = usePage().url;
    const at = url.indexOf('?');

    return `/orders/habits${at === -1 ? '' : url.slice(at)}`;
});

// ---- The trend: the figure and its change, then the line against the period before.

const figure = computed(() => {
    const now = props.reading?.now ?? null;

    return now === null ? '—' : UNITS[unit.value].format(now);
});

const change = computed(() => changeOf(props.reading?.now ?? null, props.reading?.before ?? null, { better: definition.value.better, rate: isRate.value }));

const against = computed(() => (props.period ? comparisonLine(props.period) : undefined));

// ---- Compare with: the lines it can be set beside, each in its own colour slot.

const { ticked, tick, figureColor } = useCompareWith<HabitsLine>();

const options = computed(() => definition.value.compares.map((line) => ({ key: line, label: LINES[line].label, color: figureColor(line) })));

const lines = computed<TrendLine[]>(() => {
    const reading = props.reading;

    if (!reading) {
        return [];
    }

    const own = definition.value.line;

    return [
        { key: own, label: label.value, color: 'var(--series-1)', values: reading.series[own] ?? [], previous: reading.previous ?? undefined, format: UNITS[unit.value].format, scale: 'figure' },
        ...definition.value.compares
            .filter((line) => ticked.value.includes(line))
            .map((line) => ({
                key: line,
                label: LINES[line].label,
                color: figureColor(line),
                values: reading.series[line] ?? [],
                format: UNITS[LINES[line].unit].format,
                scale: LINES[line].unit,
                axis: UNITS[LINES[line].unit].axis,
            })),
    ];
});

// ---- The breakdown: a tab a part, each part's own figure over its weight.

const part = ref<HabitsPart>(props.parts[0]);
const tabs = computed<BreakdownTab<HabitsPart>[]>(() => props.parts.map((value) => ({ value, label: PARTS[value].tab, fixed: PARTS[value].fixed })));

function nameOf(key: string): string {
    return part.value === 'tier' ? (props.tierNames[key] ?? (key || __('No tier'))) : key === '' ? __('No orders in the last year') : salesChannelLabel(key);
}

/** The tiers in the programme's order, lowest first; no tier last. */
const tierOrder = computed(() => Object.keys(props.tierNames));
const tierRank = (key: string): number => (key === '' ? Number.MAX_SAFE_INTEGER : tierOrder.value.indexOf(key) === -1 ? tierOrder.value.length : tierOrder.value.indexOf(key));

const rows = computed<BreakdownRow[]>(() => {
    // A fixed set lists every part; an open one those with Members in either period.
    const found = (props.reading?.breakdown[part.value] ?? []).filter((row) => PARTS[part.value].fixed || row.now !== null || row.before !== null || row.weight > 0);
    const ordered = part.value === 'tier' ? [...found].sort((a, b) => tierRank(a.key) - tierRank(b.key)) : found;

    return ordered.map((row) => ({ key: row.key, name: nameOf(row.key), value: row.now, previous: row.before, weight: row.weight }));
});
</script>

<template>
    <CdpLayout :title="label" :back-href="back">
        <AnalyticsEmpty v-if="unavailable || !period || !asOf || !firstOrderOn || !reading" :unavailable="unavailable" />

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare />

            <MeasureTrendCard
                :previous-label="comparisonLegend(period)"
                :measure="label"
                :figure="figure"
                :change="change"
                :against="against"
                :note="__('in the chosen dates')"
                :points="periodPoints(period)"
                :label-steps="intervalSteps(period.interval)"
                :lines="lines"
                :axis-label="UNITS[unit].axis"
                :label="pointsLabel(label, period.interval)"
            >
                <template v-if="options.length > 0" #compare>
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
                :format="UNITS[unit].format"
                :better="definition.better"
                :rate="isRate"
                :weight="{ label: definition.weight, format: formatNumber }"
                :compared="reading.before !== null"
            />
        </template>
    </CdpLayout>
</template>
