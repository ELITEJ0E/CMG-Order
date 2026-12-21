<script setup lang="ts">
import { computed } from 'vue';
import OutletSummary from '@/components/detail/OutletSummary.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { home } from '@/routes';
import { index as outletsIndex } from '@/routes/outlets';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type { OutletSummaryProps } from '@/types/detail';
import type { OutletDetailData } from '@/types/generated/Outlets';

/**
 * Outlet Details (IA v0.3, hi-fi v0.1): the outlet's summary, the same as
 * its Preview, under the page's filters. The top bar's back arrow goes to the
 * previous page, else All Outlets (the prototype's `#all-outlets`).
 */
const props = defineProps<
    OutletSummaryProps & {
        filters: DashboardFilterState;
        filterOptions: DashboardFilterOptions;
        tenantId?: number | null;
    }
>();

defineOptions({
    layout: (pageProps: { outlet: OutletDetailData }) => ({
        title: pageProps.outlet.name,
        subtitle: 'Outlet Details',
        back: outletsIndex.url(),
    }),
});

const { href } = useDashboardFilters();

/** Filter Dashboard by: the Dashboard with this outlet as its filter. */
const filterHref = computed(() =>
    href(home.url(), { outlets: [props.outlet.id] }),
);
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters :controls="['period', 'channels', 'orderTypes']" />

        <OutletSummary
            :outlet="outlet"
            :metrics="metrics"
            :channel-mix="channelMix"
            :filters="filters"
            :filter-href="filterHref"
        />
    </div>
</template>
