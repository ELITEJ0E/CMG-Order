<script setup lang="ts">
import MeasureBreakdownPanel from '@/components/measure/MeasureBreakdownPanel.vue';
import type { BreakdownDimension } from '@/components/measure/MeasureBreakdownPanel.vue';
import MeasureHoursPanel from '@/components/measure/MeasureHoursPanel.vue';
import MeasureTrendPanel from '@/components/measure/MeasureTrendPanel.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import Tile from '@/components/page/Tile.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import { metricDefinitions } from '@/data/metrics';
import { __ } from '@/i18n';
import { operations } from '@/routes';
import { fulfillment } from '@/routes/operations';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type { HourFigureData } from '@/types/generated/Operations';
import type {
    MeasureBreakdownRowData,
    MetricData,
} from '@/types/generated/Shared';

type OperationsMeasureId =
    | 'prepTime'
    | 'serveTime'
    | 'deliveryTime'
    | 'fulfillmentRate'
    | 'cancellationRate'
    | 'refundRate';

/**
 * An operations measure's page (hi-fi v0.1 `prep-time` and the rest): a time
 * through the day by hour or by weekday and hour, or a rate through the
 * period, then the measure by outlet, channel or order type, worst first.
 * Back goes to Performance for a time, Fulfillment for a rate.
 */
defineProps<{
    measure: OperationsMeasureId;
    metric: MetricData;
    hours: { byHour: HourFigureData[]; byWeekdayHour: HourFigureData[] } | null;
    breakdowns: Partial<Record<BreakdownDimension, MeasureBreakdownRowData[]>>;
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

defineOptions({
    layout: (pageProps: { measure: OperationsMeasureId }) => ({
        title: __(metricDefinitions[pageProps.measure].label),
        back: pageProps.measure.endsWith('Time')
            ? operations.url()
            : fulfillment.url(),
    }),
});
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters />

        <TileGrid>
            <Tile size="full">
                <MeasureHoursPanel
                    v-if="hours"
                    :id="measure"
                    :metric="metric"
                    :hours="hours"
                />
                <MeasureTrendPanel
                    v-else
                    :id="measure"
                    :metric="metric"
                    :filters="filters"
                />
            </Tile>
            <Tile size="full">
                <MeasureBreakdownPanel
                    :id="measure"
                    :breakdowns="breakdowns"
                    :share-of="
                        measure === 'deliveryTime'
                            ? __('Share of Delivery Orders')
                            : __('Share of Orders')
                    "
                />
            </Tile>
        </TileGrid>
    </div>
</template>
