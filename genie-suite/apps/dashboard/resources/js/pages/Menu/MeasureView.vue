<script setup lang="ts">
import { computed } from 'vue';
import MeasureBreakdownPanel from '@/components/measure/MeasureBreakdownPanel.vue';
import type { BreakdownDimension } from '@/components/measure/MeasureBreakdownPanel.vue';
import MeasureTrendPanel from '@/components/measure/MeasureTrendPanel.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import Tile from '@/components/page/Tile.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import { metricDefinitions } from '@/data/metrics';
import { __ } from '@/i18n';
import { margin, popularity } from '@/routes/menu';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type {
    MeasureBreakdownRowData,
    MetricData,
} from '@/types/generated/Shared';

type MenuMeasureId =
    | 'foodCost'
    | 'avgSellingPrice'
    | 'recipeCostPerUnit'
    | 'unitsSold';

/**
 * A menu measure's page (hi-fi v0.1 `food-cost`, `average-selling-price`,
 * `units-sold`, and recipe cost per unit): its trend through the period,
 * then the measure by category or item, with each row's share of what it is
 * averaged over. Units sold is a trend only. Back goes to the page its card
 * is on: Popularity for units sold, Margin for the rest.
 */
const props = defineProps<{
    measure: MenuMeasureId;
    metric: MetricData;
    breakdowns: Partial<Record<BreakdownDimension, MeasureBreakdownRowData[]>>;
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

defineOptions({
    layout: (pageProps: { measure: MenuMeasureId }) => ({
        title: __(metricDefinitions[pageProps.measure].label),
        back:
            pageProps.measure === 'unitsSold' ? popularity.url() : margin.url(),
    }),
});

/** Food cost is averaged over net sales; a price or a unit cost over units. */
const shareOf = computed(() =>
    props.measure === 'foodCost'
        ? __('Share of Net Sales')
        : __('Share of Units'),
);
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters />

        <TileGrid>
            <Tile size="full">
                <MeasureTrendPanel
                    :id="measure"
                    :metric="metric"
                    :filters="filters"
                />
            </Tile>
            <Tile v-if="Object.keys(breakdowns).length > 0" size="full">
                <MeasureBreakdownPanel
                    :id="measure"
                    :breakdowns="breakdowns"
                    :share-of="shareOf"
                />
            </Tile>
        </TileGrid>
    </div>
</template>
