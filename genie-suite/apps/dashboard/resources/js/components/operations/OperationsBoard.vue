<script setup lang="ts">
import OutletsByMeasurePanel from '@/components/operations/OutletsByMeasurePanel.vue';
import MetricCard from '@/components/page/MetricCard.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import Tile from '@/components/page/Tile.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { operationsNote } from '@/lib/kpi-notes';
import { measurePath } from '@/lib/measure-page';
import { OPERATIONS_TABLES } from '@/lib/operations-tables';
import type {
    OperationsMeasure,
    OperationsTable,
} from '@/lib/operations-tables';
import type { DashboardFilterState } from '@/types/dashboard';
import type { OutletOperationsRowData } from '@/types/generated/Outlets';
import type { MetricData } from '@/types/generated/Shared';

/**
 * An Operations page (IA v0.3 Performance and Fulfillment): three KPI cards,
 * each naming the outlet behind it, then every outlet in scope ranked on the
 * selected measure, worst first.
 */
defineProps<{
    /** Which page: its measures and its outlet table (OPERATIONS_TABLES). */
    table: OperationsTable;
    metrics: Partial<Record<OperationsMeasure, MetricData>>;
    outlets: OutletOperationsRowData[];
    filters: DashboardFilterState;
}>();

const { href } = useDashboardFilters();
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters />

        <TileGrid>
            <Tile
                v-for="{ id } in OPERATIONS_TABLES[table].measures"
                :key="id"
                size="kpi"
            >
                <MetricCard
                    :id="id"
                    :metric="metrics[id]"
                    :filters="filters"
                    :note="operationsNote(id, metrics[id])"
                    :href="href(measurePath(id)!)"
                />
            </Tile>

            <Tile size="full">
                <OutletsByMeasurePanel :table="table" :outlets="outlets" />
            </Tile>
        </TileGrid>
    </div>
</template>
