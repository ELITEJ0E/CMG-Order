<script setup lang="ts">
import { computed } from 'vue';
import TrendChart from '@/components/charts/TrendChart.vue';
import type { Side, TrendLine } from '@/components/charts/TrendChart.vue';
import PanelPendingMart from '@/components/dashboard/PanelPendingMart.vue';
import { PanelEmpty } from '@/components/panel';
import { useComparison } from '@/composables/useComparison';
import { useToday } from '@/composables/useToday';
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { figureSides, metricAxis } from '@/lib/figure-picks';
import { formatMetric, metricDefinition } from '@/lib/metrics';
import {
    axisLabel,
    onPoints,
    pointInProgress,
    tradedSpan,
    trendPoints,
} from '@/lib/trend-chart';
import type { DashboardFilterState } from '@/types/dashboard';
import type { MetricData, TrendInterval } from '@/types/generated/Shared';

export type TrendFigure = {
    id: MetricId;
    metric?: MetricData | null;
    /** A CSS colour: var(--data-1). */
    color: string;
};

/**
 * Figures through the period, one line each, or why they cannot be drawn.
 * The points are the server's (hi-fi v1.2's interval rule, MetricData's
 * `interval`): a day's hours, from the first to the last that traded; a
 * point a day up to a month; then weeks, months and years. A measure the
 * marts hold a day at a time has no line over a single day (HITL 34 a): its
 * figure stands alone. One figure draws its comparison and a legend. Several
 * (a detail's picked figure tabs, which are then the key) draw neither,
 * unless `comparison` says the first is the measure and the rest are set
 * beside it (a measure's Compare with): then the first keeps its comparison
 * and the key, and with nothing of its own to draw the chart is empty. The
 * first picked unit takes the left axis, a second unit the right and a
 * third a hidden scale (`figureSides`). A figure cut on other points than the first's (weeks
 * against days) is left off rather than drawn out of step.
 */
const props = defineProps<{
    /** In picked order: the first sets the left axis. */
    figures: TrendFigure[];
    filters: DashboardFilterState;
    /** The first is the measure, drawn with its comparison and a key. */
    comparison?: boolean;
    /** Where the key goes instead of over the chart (TrendChart's `legendTo`). */
    legendTo?: string;
}>();

const { legend } = useComparison();

const single = computed(() => props.figures.length === 1);
/** The first figure's comparison and the key are drawn. */
const keyed = computed(() => single.value || props.comparison);
const first = computed(() => props.figures[0]);
const pending = computed(() =>
    keyed.value ? metricDefinition(first.value.id).missingMart : undefined,
);

function hasLine({ id, metric }: TrendFigure): boolean {
    return (
        !metricDefinition(id).missingMart && (metric?.series.length ?? 0) > 0
    );
}

/**
 * Figures with something to draw (a source, and a series this period) on
 * the first such figure's points; none when the measure compared has none.
 */
const drawable = computed(() => {
    if (props.comparison && !hasLine(first.value)) {
        return [];
    }

    const figures = props.figures.filter(hasLine);
    const cut = figures[0]?.metric?.interval;

    return figures.filter(({ metric }) => metric!.interval === cut);
});

/** The points the figures are on: the first's, as the server cut them. */
const interval = computed<TrendInterval>(
    () => drawable.value[0]?.metric?.interval ?? 'day',
);

const allPoints = computed(() =>
    trendPoints(props.filters.startDate, props.filters.endDate, interval.value),
);

/** A single day read a day at a time: one point, so no line (HITL 34 a). */
const dailyOnly = computed(
    () =>
        props.filters.startDate === props.filters.endDate &&
        interval.value === 'day',
);

const today = useToday();

/** Each figure's line and comparison on every point. */
const series = computed(() =>
    drawable.value.map((figure) => ({
        values: onPoints(figure.metric!.series, allPoints.value.length),
        previous:
            keyed.value &&
            figure === first.value &&
            figure.metric!.previousSeries.length
                ? onPoints(
                      figure.metric!.previousSeries,
                      allPoints.value.length,
                  )
                : undefined,
    })),
);

/**
 * The point still trading: the one today is in, or under Today the last
 * hour read (the series runs to it).
 */
const inProgress = computed(() =>
    pointInProgress(
        allPoints.value,
        today.value,
        interval.value === 'hour'
            ? Math.max(
                  0,
                  ...drawable.value.map(
                      ({ metric }) => metric!.series.length - 1,
                  ),
              )
            : null,
    ),
);

/**
 * The points drawn: every one, but by the hour only those from the first to
 * the last hour that traded on either side, and up to the hour in progress.
 */
const shown = computed<[number, number]>(() => {
    const last = allPoints.value.length - 1;

    if (interval.value !== 'hour') {
        return [0, last];
    }

    const span = tradedSpan(
        series.value.flatMap(({ values, previous }) =>
            previous ? [values, previous] : [values],
        ),
    );

    if (span === null) {
        return [0, last];
    }

    return [span[0], Math.max(span[1], inProgress.value ?? -1)];
});

const points = computed(() =>
    allPoints.value.slice(shown.value[0], shown.value[1] + 1),
);

const soFar = computed(() =>
    inProgress.value === null ? null : inProgress.value - shown.value[0],
);

function cut<T>(values: T[]): T[] {
    return values.slice(shown.value[0], shown.value[1] + 1);
}

const sides = computed(() =>
    figureSides(
        drawable.value.map((figure) => figure.id),
        metricAxis,
    ),
);

function sideOf(id: MetricId): Side {
    if (sides.value.right.includes(id)) {
        return 'right';
    }

    return sides.value.third.includes(id) ? 'third' : 'left';
}

const lines = computed<TrendLine[]>(() =>
    drawable.value.map(({ id, color }, index) => {
        const { values, previous } = series.value[index];

        return {
            key: id,
            label: __(metricDefinition(id).label),
            color,
            values: cut(values),
            previous: previous ? cut(previous) : undefined,
            format: (value: number) => formatMetric(id, value),
            side: sideOf(id),
        };
    }),
);

/** An axis' labels, from the first figure on it. */
function scale(id: MetricId | undefined) {
    if (id === undefined) {
        return undefined;
    }

    const { format } = metricDefinition(id);

    return (value: number) => axisLabel(format, value);
}

const left = computed(() => scale(sides.value.left[0]));
const right = computed(() => scale(sides.value.right[0]));

const BY: Record<TrendInterval, string> = {
    hour: ':measure by hour',
    day: ':measure by day',
    week: ':measure by week',
    month: ':measure by month',
    year: ':measure by year',
};

const chartLabel = computed(() =>
    __(BY[interval.value], {
        measure: props.figures
            .map(({ id }) => __(metricDefinition(id).label))
            .join(', '),
    }),
);
</script>

<template>
    <PanelPendingMart v-if="pending" :missing-mart="pending" />
    <PanelEmpty
        v-else-if="lines.length === 0 || points.length === 0"
        variant="inline"
        :message="__('No data for this period.')"
    />
    <PanelEmpty
        v-else-if="dailyOnly"
        variant="inline"
        :message="
            __('No hourly figures for this measure: its figure is the day\'s.')
        "
    />
    <TrendChart
        v-else
        :points="points"
        :interval="interval"
        :so-far="soFar"
        :lines="lines"
        :axis-label="left!"
        :right-axis-label="right"
        :legend="keyed"
        :legend-to="legendTo"
        :previous-label="legend"
        :label="chartLabel"
    >
        <template v-if="$slots.aside" #aside><slot name="aside" /></template>
    </TrendChart>
</template>
