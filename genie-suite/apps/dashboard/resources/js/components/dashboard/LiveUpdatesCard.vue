<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { Link } from '@inertiajs/vue3';
import { IconChevronRight, IconFilter } from '@tabler/icons-vue';
import { computed } from 'vue';
import MiniSpark from '@/components/dashboard/MiniSpark.vue';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { __ } from '@/i18n';
import { arrowedChange, changeStatus } from '@/lib/change-status';
import {
    filtersFromCompareRange,
    filtersFromRange,
    parseIsoDate,
} from '@/lib/date-range';
import { formatWeekday } from '@/lib/format';
import { measurePath } from '@/lib/measure-page';
import { metricFigureSection, metricPointsSection } from '@/lib/metric-sheet';
import { formatMetric, metricDefinition } from '@/lib/metrics';
import { sales } from '@/routes';
import type { DashboardFilterState } from '@/types/dashboard';
import type { LiveTradingData } from '@/types/generated/Sales';

/**
 * Live Updates (hi-fi v0.1, My Dashboard): today's sales and orders so far
 * against the same weekday a week before, to the same hour. Each tile opens
 * Sales for today; Filter Dashboard by Today puts the whole page on it, with
 * the same comparison day.
 */
const props = defineProps<{
    live: LiveTradingData;
}>();

const { filters, href, apply } = useDashboardFilters();

const FIGURES = ['todaySales', 'todayOrders'] as const;

/** The page each tile opens, for today. */
const TILE_PAGES = { todaySales: 'netSales', todayOrders: 'orders' } as const;

/** Today against the live comparison day, as filters. */
const todayScope = computed<Partial<DashboardFilterState> | null>(() => {
    const day = parseIsoDate(props.live.day);
    const before = parseIsoDate(props.live.comparisonDay);

    if (!day) {
        return null;
    }

    return {
        ...filtersFromRange({ start: day, end: day }),
        ...(before
            ? {
                  compare: 'previous' as const,
                  ...filtersFromCompareRange({ start: before, end: before }),
              }
            : {}),
    };
});

const asOf = computed(() => {
    const { day, throughHour } = props.live;

    if (day === null || throughHour === null) {
        return __('Live');
    }

    return __('Live, :day to :hour', {
        day: new Date(`${day}T00:00:00`).toLocaleDateString([], {
            weekday: 'short',
            day: 'numeric',
            month: 'short',
        }),
        hour: `${String(throughHour + 1).padStart(2, '0')}:00`,
    });
});

const tiles = computed(() =>
    FIGURES.map((id) => {
        const metric = props.live[id];
        const { value, previous } = metric;
        const change =
            value !== null && previous !== null && previous > 0
                ? ((value - previous) / previous) * 100
                : null;
        const rounded = change === null ? null : Math.round(change * 10) / 10;
        const status = changeStatus(rounded);

        return {
            id,
            href: href(
                measurePath(TILE_PAGES[id]) ?? sales.url(),
                todayScope.value ?? undefined,
            ),
            label: __(metricDefinition(id).label),
            value: formatMetric(id, value),
            // Coloured text, no pill; within the threshold grey with no arrow.
            change: rounded === null ? null : arrowedChange(rounded),
            status,
            comparison:
                previous === null || props.live.comparisonDay === null
                    ? null
                    : __('vs :value last :day', {
                          value: formatMetric(id, previous),
                          day: formatWeekday(props.live.comparisonDay),
                      }),
            series: Object.values(metric.series),
        };
    }),
);

/**
 * The card in the Excel export: each tile's figure so far against the
 * comparison day, then its running total hour by hour.
 */
useExportSection(() => {
    const { day, comparisonDay } = props.live;

    if (day === null) {
        return null;
    }

    const days = {
        start: day,
        end: day,
        compareStart: comparisonDay,
        compareEnd: comparisonDay,
    };

    return FIGURES.flatMap((id) => {
        const metric = props.live[id];
        const points = metricPointsSection(id, metric, days, {
            title: __(':measure, running total by hour', {
                measure: __(metricDefinition(id).label),
            }),
        });

        return [
            metricFigureSection(id, metric, days),
            ...(points ? [points] : []),
        ];
    });
});

function filterByToday() {
    if (filters.value && todayScope.value) {
        apply({ ...filters.value, ...todayScope.value });
    }
}
</script>

<template>
    <section class="live" :aria-label="__('Live Updates')">
        <header class="live-head">
            <span class="live-title">
                <span
                    class="live-pulse"
                    role="img"
                    :aria-label="asOf"
                    :title="asOf"
                    ><i
                /></span>
                <h3>{{ __('Live Updates') }}</h3>
            </span>
            <button
                v-if="todayScope"
                type="button"
                class="live-filter"
                @click="filterByToday"
            >
                <IconFilter aria-hidden="true" />
                {{ __('Filter Dashboard by Today') }}
            </button>
        </header>
        <div v-if="live.day !== null" class="live-tiles">
            <Link
                v-for="tile in tiles"
                :key="tile.id"
                :href="tile.href"
                class="live-tile"
            >
                <span class="live-tile-head">
                    <span class="live-tile-label">{{ tile.label }}</span>
                    <IconChevronRight
                        class="live-tile-chev"
                        aria-hidden="true"
                    />
                </span>
                <span class="live-tile-row">
                    <span class="live-tile-value">{{ tile.value }}</span>
                    <span
                        v-if="tile.change"
                        class="live-tile-change"
                        :class="`live-tile-change--${tile.status}`"
                        >{{ tile.change }}</span
                    >
                    <span v-if="tile.comparison" class="live-tile-cmp">{{
                        tile.comparison
                    }}</span>
                    <MiniSpark
                        class="live-tile-spark"
                        :values="tile.series"
                        :status="tile.status"
                        :width="227"
                        :height="48"
                        fill
                    />
                </span>
            </Link>
        </div>
        <p v-else class="live-none">
            {{ __('No outlet has reported in the last five weeks.') }}
        </p>
    </section>
</template>
