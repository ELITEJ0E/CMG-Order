<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { computed, ref, useId, useTemplateRef, watch } from 'vue';
import type { Change } from '@/change';
import ChangePill from '@/components/page/ChangePill.vue';
import Panel from '@/components/page/Panel.vue';
import { changeCellOf, figureCell, textCell } from '@/exportCells';
import { __ } from '@/i18n';
import { DAY_STEPS, FIGURE_COLORS, togglePick } from '@/trend';
import type { ChartPoint } from '@/trend';
import TrendChart from './TrendChart.vue';
import type { TrendLine } from './TrendChart.vue';

export type TrendFigure = {
    key: string;
    label: string;
    /** What the figure counts, on its tile. */
    tip: string;
    /** The tile's figure, printed: "9,224". */
    value: string;
    /** The tile's change against the period before. */
    change: Change | null;
    /** A value in the tooltip. */
    format: (value: number) => string;
    /** A value axis label: 10K. */
    axisLabel: (value: number) => string;
    /** Its scale: figures with the same one share an axis ('count', 'money'). */
    unit: string;
    /** One value a point. */
    series: (number | null)[];
    /** The period before, point N under point N. */
    previous?: (number | null)[] | null;
};

/** Another record on the chart (Compare vouchers): its own line of the figure in hand, in its colour slot. */
export type ComparedLine = {
    key: string;
    label: string;
    /** A CSS colour, kept while it stays picked. */
    color: string;
    /** Each figure's values, by the figure's key, point N under point N. */
    series: Record<string, (number | null)[]>;
};

/**
 * A record's trend card (CDP hi-fi v1.0 `shell.js` `entityTrend`, the design system's detail trend: the Dashboard's
 * DetailTrendCard): a tile a figure, each with its change against the period before and coloured by its place, that
 * puts its figure on the chart under them. Several can be on at once, on three scales at most (`togglePick`): the
 * first picked unit takes the left axis, a second the right, a third a scale of its own. The first starts picked; the
 * last stays on. One figure draws the period before, and its key (it and the period before) sits in the title row;
 * several have the tiles as their key.
 *
 * With other records picked (`compared`, `shell.js` `comparePicker` on the Voucher page), the chart shows one figure,
 * the one ticked last: this record (`subject`) in Beely blue and each picked record a line of its own, keyed over the
 * chart, with no period before. A tile then picks that one figure. The picker goes in the `compare` slot.
 *
 * In the page's Excel export: the tiles (each figure and its change), then the chart's points (TrendChart).
 */
const props = withDefaults(
    defineProps<{
        title: string;
        /** Under the title: the days it covers. */
        description?: string;
        figures: TrendFigure[];
        points: ChartPoint[];
        labelSteps?: readonly number[];
        /** What the chart says when no picked figure has a value in the period. */
        empty: string;
        /** Other records on the chart, one figure at a time. */
        compared?: ComparedLine[];
        /** This record's name in the key, beside the compared ones. */
        subject?: string;
        /** The dashed line's key: the period's comparison (`comparisonLegend`); "Previous Period" without one. */
        previousLabel?: string;
    }>(),
    { description: undefined, labelSteps: () => DAY_STEPS, compared: () => [], subject: undefined, previousLabel: undefined },
);

defineSlots<{
    /** A Compare picker in the title row. */
    compare?: () => unknown;
}>();

const tiles = useTemplateRef<HTMLElement>('tiles');

useExportSection(
    () =>
        props.figures.length === 0
            ? null
            : {
                  columns: ['', __('Figure'), __('Change')],
                  rows: props.figures.map((figure) => [textCell(figure.label), figureCell(figure.value), changeCellOf(figure.change)]),
              },
    () => tiles.value,
);

const picked = ref<string[]>(props.figures.length ? [props.figures[0].key] : []);

// Another set of figures starts again on its first.
watch(
    () => props.figures.map((figure) => figure.key),
    (keys) => {
        if (!picked.value.every((key) => keys.includes(key))) {
            picked.value = keys.length ? [keys[0]] : [];
        }
    },
);

/** The title row's place for the chart's key. */
const keyId = `trend-key-${useId()}`;

const unitOf = (key: string): string => props.figures.find((figure) => figure.key === key)?.unit ?? key;

function colorOf(key: string): string {
    const index = props.figures.findIndex((figure) => figure.key === key);

    return FIGURE_COLORS[Math.max(0, index) % FIGURE_COLORS.length];
}

const comparing = computed(() => props.compared.length > 0);

// Picking records keeps the figure ticked last.
watch(comparing, (now) => {
    if (now && picked.value.length > 1) {
        picked.value = picked.value.slice(-1);
    }
});

function toggle(key: string) {
    picked.value = comparing.value ? [key] : togglePick(picked.value, key, unitOf);
}

const pickedFigures = computed(() =>
    picked.value.map((key) => props.figures.find((figure) => figure.key === key)).filter((figure): figure is TrendFigure => figure !== undefined),
);

const single = computed(() => pickedFigures.value.length === 1);

const lines = computed<TrendLine[]>(() => {
    if (comparing.value) {
        const figure = pickedFigures.value.at(-1);

        return figure === undefined
            ? []
            : [
                  { key: figure.key, label: props.subject ?? figure.label, color: 'var(--series-1)', values: figure.series, format: figure.format },
                  ...props.compared.map((other) => ({
                      key: `compared-${other.key}`,
                      label: other.label,
                      color: other.color,
                      values: other.series[figure.key] ?? [],
                      format: figure.format,
                  })),
              ];
    }

    return pickedFigures.value.map((figure) => ({
        key: figure.key,
        label: figure.label,
        color: colorOf(figure.key),
        values: figure.series,
        previous: single.value ? (figure.previous ?? undefined) : undefined,
        format: figure.format,
        scale: figure.unit,
        axis: figure.axisLabel,
    }));
});

const figureOf = (key: string | undefined) => props.figures.find((figure) => figure.key === key);
// The first picked figure's unit is the left axis; a line in another unit brings its own labels.
const leftAxis = computed(() => (comparing.value ? pickedFigures.value.at(-1)?.axisLabel : figureOf(picked.value[0])?.axisLabel) ?? String);

const nothing = computed(() => lines.value.every((line) => line.values.every((value) => value === null)));

const chartLabel = computed(() =>
    comparing.value
        ? __(':measure by day: :names', { measure: pickedFigures.value.at(-1)?.label ?? '', names: lines.value.map((line) => line.label).join(', ') })
        : __(':measure by day', { measure: pickedFigures.value.map((figure) => figure.label).join(', ') }),
);
</script>

<template>
    <Panel :title="title" :description="description" panel-class="trend-card">
        <template #actions>
            <div :id="keyId" class="trend-card-key" />
            <slot name="compare" />
        </template>

        <div class="@container">
            <div ref="tiles" class="trend-tiles" :style="{ '--tiles': figures.length }" role="group" :aria-label="__('Figures on the chart')">
                <button
                    v-for="figure in figures"
                    :key="figure.key"
                    type="button"
                    class="trend-tile"
                    :style="{ '--ft': colorOf(figure.key) }"
                    :aria-pressed="comparing ? picked.at(-1) === figure.key : picked.includes(figure.key)"
                    :title="figure.tip"
                    :data-test="`tile-${figure.key}`"
                    @click="toggle(figure.key)"
                >
                    <span class="trend-tile-n"><i class="trend-tile-k" aria-hidden="true" />{{ figure.label }}</span>
                    <span class="trend-tile-v">
                        <span class="trend-tile-num">{{ figure.value }}</span>
                        <ChangePill v-if="figure.change" :change="figure.change" />
                    </span>
                </button>
            </div>
        </div>

        <p v-if="nothing" class="data-tbl-empty" data-test="trend-empty">{{ empty }}</p>
        <TrendChart
            v-else
            :points="points"
            :label-steps="labelSteps"
            :lines="lines"
            :axis-label="leftAxis"
            :legend="single || comparing"
            :legend-to="comparing ? undefined : `#${keyId}`"
            :previous-label="previousLabel ?? __('Previous Period')"
            :label="chartLabel"
        />
    </Panel>
</template>
