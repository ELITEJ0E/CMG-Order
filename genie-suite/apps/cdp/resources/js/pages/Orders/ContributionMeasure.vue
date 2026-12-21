<script setup lang="ts">
import { computed, ref } from 'vue';
import { analyticsQuery } from '@/analytics';
import { changeOf } from '@/change';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import OutletFilter from '@/components/analytics/OutletFilter.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import type { TrendLine } from '@/components/charts/TrendChart.vue';
import CompareToggles from '@/components/measure/CompareToggles.vue';
import { useCompareWith } from '@/components/measure/compareWith';
import MeasureBreakdownCard from '@/components/measure/MeasureBreakdownCard.vue';
import type { BreakdownRow, BreakdownTab } from '@/components/measure/MeasureBreakdownCard.vue';
import MeasureTrendCard from '@/components/measure/MeasureTrendCard.vue';
import { figures, MEASURES, partLabels, partName, UNITS } from '@/contribution';
import type { ContributionFigure } from '@/contribution';
import { __ } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { comparisonColumnName, comparisonLegend, comparisonLine } from '@/periodScope';
import { intervalSteps, periodPoints, pointsLabel } from '@/trend';
import type { AnalyticsBase, ContributionMeasure, ContributionPart, ContributionReading, OrderSplit, OutletChoice } from '@/types/cdp';

/**
 * A Member Contribution figure's page (CDP hi-fi v1.0 `member-share.html`, `member-sales.html`, `guest-sales.html`,
 * `member-aov.html`, and Ordering Habits' `member-orders.html`; `shell.js` `trendPage`; HITL 3 group A, A3 and A4),
 * opened from its card: the figure day by day against the period before, at the outlets picked, beside the lines
 * Compare with sets by it, then its breakdown. A sum (`k1`)
 * gives each part's figure and share; a share or an average (`k2`) each part's own, over its weight. Totals only.
 */
const props = defineProps<
    AnalyticsBase & {
        measure: ContributionMeasure;
        outlets?: OutletChoice;
        contribution?: ContributionReading;
        outletNames?: Record<string, string>;
        tierNames: Record<string, string>;
    }
>();

const all = figures();
const PARTS = partLabels();
const definition = computed(() => MEASURES[props.measure]);
const own = computed(() => all[definition.value.figure]);
const unit = computed(() => UNITS[own.value.unit]);
const isRate = computed(() => own.value.unit === 'rate');
const query = computed(() => analyticsQuery(props.period, props.outlets?.picked));

// ---- The trend: the figure and its change, then the line against the period before.

const now = computed(() => (props.contribution ? own.value.of(props.contribution.now) : null));
const before = computed(() => (props.contribution?.before ? own.value.of(props.contribution.before) : null));
const figure = computed(() => (now.value === null ? '—' : unit.value.format(now.value)));
const change = computed(() => changeOf(now.value, before.value, { better: definition.value.better, rate: isRate.value }));
const against = computed(() => (props.period ? comparisonLine(props.period) : undefined));

const series = (key: ContributionFigure, points: OrderSplit[]): (number | null)[] => points.map((point) => all[key].of(point));

// ---- Compare with: the lines it can be set beside, each in its own colour slot.

const { ticked, tick, figureColor } = useCompareWith<ContributionFigure>();

const options = computed(() => definition.value.compares.map((compare) => ({ key: compare.figure, label: all[compare.figure].label, color: figureColor(compare.figure) })));

const lines = computed<TrendLine[]>(() => {
    const reading = props.contribution;

    if (!reading) {
        return [];
    }

    const key = definition.value.figure;

    return [
        {
            key,
            label: own.value.label,
            color: 'var(--series-1)',
            values: series(key, reading.series),
            previous: reading.previous ? series(key, reading.previous) : undefined,
            format: unit.value.format,
            scale: 'figure',
        },
        // On the figure's axis (`left`), or its unit's scale: Member Orders and Member AOV beside Member Sales (`member-sales.html`).
        ...definition.value.compares
            .filter((compare) => ticked.value.includes(compare.figure))
            .map((compare) => ({
                key: compare.figure,
                label: all[compare.figure].label,
                color: figureColor(compare.figure),
                values: series(compare.figure, reading.series),
                format: UNITS[all[compare.figure].unit].format,
                scale: compare.left ? 'figure' : all[compare.figure].unit,
                axis: UNITS[all[compare.figure].unit].axis,
            })),
    ];
});

// ---- The breakdown: a tab a part.

const part = ref<ContributionPart>(definition.value.parts[0]);
const tabs = computed<BreakdownTab<ContributionPart>[]>(() => definition.value.parts.map((value) => ({ value, label: PARTS[value].tab, fixed: PARTS[value].fixed })));
const weight = computed(() => (definition.value.weight ? all[definition.value.weight] : null));

/** The tiers in the programme's order, lowest first; no tier last. */
const tierOrder = computed(() => Object.keys(props.tierNames));
const tierRank = (key: string): number => (key === '' ? Number.MAX_SAFE_INTEGER : tierOrder.value.indexOf(key) === -1 ? tierOrder.value.length : tierOrder.value.indexOf(key));

const rows = computed<BreakdownRow[]>(() => {
    const found = (props.contribution?.breakdown[part.value] ?? []).filter((row) => row.now.orders > 0 || (row.before?.orders ?? 0) > 0);
    const ordered = part.value === 'tier' ? [...found].sort((a, b) => tierRank(a.key) - tierRank(b.key)) : found;

    return ordered.map((row) => ({
        key: row.key,
        name: partName(part.value, row.key, { outlets: props.outletNames, tiers: props.tierNames }),
        value: own.value.of(row.now),
        previous: row.before ? own.value.of(row.before) : null,
        weight: weight.value ? (weight.value.of(row.now) ?? 0) : undefined,
    }));
});
</script>

<template>
    <CdpLayout :title="own.label" :back-href="`${definition.back ?? '/orders/contribution'}${query}`">
        <AnalyticsEmpty v-if="unavailable || !period || !asOf || !firstOrderOn || !contribution || !outlets" :unavailable="unavailable" />

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare>
                <OutletFilter :choice="outlets" />
            </PeriodPicker>

            <MeasureTrendCard
                :previous-label="comparisonLegend(period)"
                :measure="own.label"
                :figure="figure"
                :change="change"
                :against="against"
                :note="__('in the chosen dates')"
                :points="periodPoints(period)"
                :label-steps="intervalSteps(period.interval)"
                :lines="lines"
                :axis-label="unit.axis"
                :label="pointsLabel(own.label, period.interval)"
            >
                <template v-if="definition.compares.length" #compare>
                    <CompareToggles :model-value="ticked" :options="options" @update:model-value="tick" />
                </template>
            </MeasureTrendCard>

            <MeasureBreakdownCard
                v-model:tab="part"
                :previous-column="comparisonColumnName(period)"
                :measure="own.label"
                :tabs="tabs"
                :column="PARTS[part].column"
                :noun="PARTS[part].tab"
                :rows="rows"
                :format="unit.format"
                :better="definition.better"
                :rate="isRate"
                :weight="weight ? { label: weight.label, format: UNITS[weight.unit].format } : null"
                :compared="contribution.before !== null"
                :open="PARTS[part].open"
            />
        </template>
    </CdpLayout>
</template>
