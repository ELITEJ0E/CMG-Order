<script setup lang="ts">
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@genie/ui/components/popover';
import { router } from '@inertiajs/vue3';
import { IconCheck, IconChevronDown } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import TrendChart from '@/components/charts/TrendChart.vue';
import type { TrendLine } from '@/components/charts/TrendChart.vue';
import MeasureHead from '@/components/measure/MeasureHead.vue';
import { Panel, PanelEmpty } from '@/components/panel';
import { useComparison } from '@/composables/useComparison';
import { useToday } from '@/composables/useToday';
import { __ } from '@/i18n';
import { arrowedChange, changeStatus, statusColor } from '@/lib/change-status';
import {
    compareLine,
    comparedSentence,
    noComparisonText,
} from '@/lib/compare-filter';
import { addDays, parseIsoDate, toIsoDate } from '@/lib/date-range';
import { formatPercent } from '@/lib/format';
import { formatMetric } from '@/lib/metrics';
import {
    axisLabel,
    pointInProgress,
    pointName,
    trendPoints,
} from '@/lib/trend-chart';
import type { ChartPoint } from '@/lib/trend-chart';
import type { DashboardFilterState } from '@/types/dashboard';
import type { MetricData, TrendInterval } from '@/types/generated/Shared';

/**
 * Same-Store Growth Trend (hi-fi v1.2): what is compared, said plainly, and
 * how many outlets are counted; the period's same-store growth against its
 * comparison, with no pill; then the growth of each slice against the
 * matching slice of the comparison, drawn as Net Sales Trend's line in the
 * status colour of the period's growth. The interval dropdown lists only
 * the intervals the period can use; a pick reloads the line and holds until
 * the period changes (the filters drop `interval`). Slices the comparison
 * has no sales for are left off the start.
 */
const props = defineProps<{
    /** The period's growth, its interval the line's. */
    metric: MetricData;
    /** The counted outlets' net sales on the line's points, both sides. */
    net: MetricData;
    intervals: TrendInterval[];
    outletsCounted: number;
    outletsSelling: number;
    filters: DashboardFilterState;
}>();

const { comparison, legend } = useComparison();
const today = useToday();

const INTERVAL_NAMES: Record<TrendInterval, string> = {
    hour: 'Hourly',
    day: 'Daily',
    week: 'Weekly',
    month: 'Monthly',
    year: 'Yearly',
};

const interval = computed(() => props.metric.interval);

const description = computed(() => {
    const counted =
        props.outletsCounted === props.outletsSelling
            ? __('All :count outlets included in the trend.', {
                  count: String(props.outletsCounted),
              })
            : __(':counted of :total outlets included in the trend.', {
                  counted: String(props.outletsCounted),
                  total: String(props.outletsSelling),
              });

    return comparison.value
        ? `${__(comparedSentence(comparison.value))} ${counted}`
        : counted;
});

const open = ref(false);

function choose(next: TrendInterval) {
    open.value = false;

    if (next !== interval.value) {
        router.reload({
            data: { interval: next },
            only: ['metric', 'sameStoreNet'],
        });
    }
}

const allPoints = computed(() =>
    trendPoints(props.filters.startDate, props.filters.endDate, interval.value),
);

/** Each slice's growth, null where the comparison has no sales. */
const growth = computed(() =>
    allPoints.value.map((_, index) => {
        const now = props.net.series[index];
        const then = props.net.previousSeries[index];

        return now === undefined || then == null || then <= 0
            ? null
            : (now / then - 1) * 100;
    }),
);

/**
 * The slices drawn: from the first the comparison has sales for, to the
 * period's last (by the hour, to the last hour with a figure).
 */
const shown = computed<[number, number] | null>(() => {
    const first = growth.value.findIndex((value) => value !== null);

    if (first < 0) {
        return null;
    }

    const last =
        interval.value === 'hour'
            ? growth.value.findLastIndex((value) => value !== null)
            : allPoints.value.length - 1;

    return [first, last];
});

function cut<T>(values: T[]): T[] {
    return shown.value ? values.slice(shown.value[0], shown.value[1] + 1) : [];
}

const points = computed(() => cut(allPoints.value));

const soFar = computed(() => pointInProgress(points.value, today.value));

/** The comparison's days for a slice: lined up by position, as the server's. */
function comparedPoint(point: ChartPoint): string | null {
    const periodStart = parseIsoDate(props.filters.startDate);
    const compareStart = parseIsoDate(props.filters.compareStartDate);
    const start = parseIsoDate(point.start);
    const end = parseIsoDate(point.end);

    if (!periodStart || !compareStart || !start || !end) {
        return null;
    }

    const offset = (date: Date) =>
        Math.round((date.getTime() - periodStart.getTime()) / 86_400_000);

    return pointName({
        ...point,
        start: toIsoDate(addDays(compareStart, offset(start))),
        end: toIsoDate(addDays(compareStart, offset(end))),
    });
}

function describe(index: number): string {
    const point = points.value[index];
    const against = comparedPoint(point);
    const name = pointName(point);

    return against
        ? __(':slice vs :compared', { slice: name, compared: against })
        : name;
}

const color = computed(() =>
    statusColor(changeStatus(props.metric.value, 'higher')),
);

const lines = computed<TrendLine[]>(() => {
    const offset = shown.value?.[0] ?? 0;

    return [
        {
            key: 'sameStoreGrowth',
            label: __('Same-Store Growth'),
            color: color.value,
            values: cut(growth.value),
            format: (value: number) => arrowedChange(value),
            details: (index: number) => [
                {
                    label: __('Net Sales'),
                    value: formatMetric(
                        'netSales',
                        props.net.series[index + offset],
                    ),
                    figure: props.net.series[index + offset],
                },
                {
                    label: legend.value,
                    value: formatMetric(
                        'netSales',
                        props.net.previousSeries[index + offset],
                    ),
                    figure: props.net.previousSeries[index + offset],
                },
            ],
        },
    ];
});

const chartLabel = computed(() =>
    __(':measure, :interval', {
        measure: __('Same-Store Growth'),
        interval: __(INTERVAL_NAMES[interval.value]),
    }),
);
</script>

<template>
    <Panel :title="__('Same-Store Growth Trend')" :description="description">
        <template v-if="intervals.length" #actions>
            <Popover v-model:open="open">
                <PopoverTrigger as-child>
                    <button
                        type="button"
                        class="rank-by"
                        :aria-label="
                            __('Interval: :interval', {
                                interval: __(INTERVAL_NAMES[interval]),
                            })
                        "
                    >
                        <b>{{ __(INTERVAL_NAMES[interval]) }}</b>
                        <IconChevronDown aria-hidden="true" />
                    </button>
                </PopoverTrigger>
                <PopoverContent
                    align="end"
                    :side-offset="6"
                    class="filter-pop interval-pop"
                    :aria-label="__('Interval')"
                >
                    <button
                        v-for="option in intervals"
                        :key="option"
                        type="button"
                        class="filter-opt"
                        :class="{ 'is-sel': option === interval }"
                        :aria-pressed="option === interval"
                        @click="choose(option)"
                    >
                        {{ __(INTERVAL_NAMES[option]) }}
                        <IconCheck class="filter-opt-tick" aria-hidden="true" />
                    </button>
                </PopoverContent>
            </Popover>
        </template>

        <div class="measure-trend">
            <MeasureHead
                :label="__('Same-Store Growth')"
                :value="metric.value"
                :figure="formatPercent(metric.value)"
                :against="comparison ? __(compareLine(comparison)) : undefined"
            />
            <PanelEmpty
                v-if="points.length === 0"
                variant="inline"
                :message="
                    comparison
                        ? __(noComparisonText(comparison))
                        : __('No data for this period.')
                "
            />
            <TrendChart
                v-else
                :points="points"
                :interval="interval"
                :so-far="soFar"
                :lines="lines"
                :axis-label="(value: number) => axisLabel('percent', value)"
                :legend="false"
                :describe="describe"
                :label="chartLabel"
            />
        </div>
    </Panel>
</template>
