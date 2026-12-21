<script setup lang="ts">
import NewOutletsPanel from '@/components/growth/NewOutletsPanel.vue';
import SinceOpeningPanel from '@/components/growth/SinceOpeningPanel.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import Tile from '@/components/page/Tile.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import { __ } from '@/i18n';
import { growth } from '@/routes/outlets';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type { NewOutletRowData } from '@/types/generated/Outlets';

/**
 * New Outlet Performance (hi-fi v0.1 `new-outlet-performance`): the outlets
 * opened in the last 12 months, week by week since opening against the
 * median mature outlet, then each one's weekly net sales, how far along a
 * mature outlet it is and its change (left out when none opened). Back goes
 * to Growth.
 */
defineProps<{
    outlets: NewOutletRowData[];
    matureCount: number;
    maturePerWeek: number | null;
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

defineOptions({
    layout: () => ({
        title: __('New Outlet Performance'),
        back: growth.url(),
    }),
});
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters />

        <TileGrid>
            <Tile size="full">
                <SinceOpeningPanel
                    :outlets="outlets"
                    :mature-per-week="maturePerWeek"
                    :mature-count="matureCount"
                />
            </Tile>
            <Tile v-if="outlets.length > 0" size="full">
                <NewOutletsPanel :outlets="outlets" />
            </Tile>
        </TileGrid>
    </div>
</template>
