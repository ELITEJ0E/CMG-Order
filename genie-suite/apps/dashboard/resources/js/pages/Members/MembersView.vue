<script setup lang="ts">
import AcquisitionFunnel from '@/components/members/AcquisitionFunnel.vue';
import MetricCard from '@/components/page/MetricCard.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import Tile from '@/components/page/Tile.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { memberNote } from '@/lib/kpi-notes';
import { measurePath } from '@/lib/measure-page';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type {
    FunnelStageData,
    MemberNotesData,
} from '@/types/generated/Members';
import type { MetricData } from '@/types/generated/Shared';

type MemberMetric =
    | 'activeMembers'
    | 'newMembers'
    | 'memberRetentionRate'
    | 'membersAtRisk';

/**
 * Loyalty ▸ Members (hi-fi v0.1 `#members`): are members coming back? The
 * four member figures, each opening its measure page, then the Acquisition
 * Funnel from an order to a reward.
 */
defineProps<{
    metrics: Record<MemberMetric, MetricData>;
    notes: MemberNotesData;
    funnel: FunnelStageData[];
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

const KPIS: MemberMetric[] = [
    'activeMembers',
    'newMembers',
    'memberRetentionRate',
    'membersAtRisk',
];

const { href } = useDashboardFilters();

function cardHref(id: MemberMetric): string | undefined {
    const path = measurePath(id);

    return path === undefined ? undefined : href(path);
}
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters :controls="['period', 'outlets']" />

        <TileGrid>
            <Tile v-for="id in KPIS" :key="id" size="kpi">
                <MetricCard
                    :id="id"
                    :metric="metrics[id]"
                    :filters="filters"
                    :note="memberNote(id, notes)"
                    :href="cardHref(id)"
                />
            </Tile>
            <Tile size="full">
                <AcquisitionFunnel :stages="funnel" />
            </Tile>
        </TileGrid>
    </div>
</template>
