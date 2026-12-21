<script setup lang="ts">
import { computed } from 'vue';
import DeltaCell from '@/components/dashboard/DeltaCell.vue';
import AllOutletsPanel from '@/components/outlets/AllOutletsPanel.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import { useComparison } from '@/composables/useComparison';
import { __ } from '@/i18n';
import { compareLine } from '@/lib/compare-filter';
import { formatNumber } from '@/lib/format';
import { changePctCell } from '@/lib/metrics';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type {
    OutletOperationsRowData,
    OutletSalesRowData,
    SameStoreGrowthData,
} from '@/types/generated/Outlets';

/**
 * All Outlets (hi-fi v1.2, HITL 45 a): Same-Store Growth, then every outlet
 * in scope in one table (AllOutletsPanel).
 */
const props = defineProps<{
    sameStoreGrowth: SameStoreGrowthData;
    sales: OutletSalesRowData[];
    operations: OutletOperationsRowData[];
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

const { comparison } = useComparison();

const sameStore = computed(() =>
    changePctCell(props.sameStoreGrowth.changePct),
);
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters />

        <p class="page-line">
            <b class="page-line-title">{{ __('Same-Store Growth') }}</b>
            <template v-if="sameStoreGrowth.changePct !== null">
                <DeltaCell v-bind="sameStore" keep />
                <span>
                    {{
                        __(
                            'net sales of the :count outlets that traded through both periods, :against',
                            {
                                count: formatNumber(
                                    sameStoreGrowth.outletCount,
                                ),
                                against: comparison
                                    ? __(compareLine(comparison))
                                    : '',
                            },
                        )
                    }}
                </span>
            </template>
            <span v-else-if="comparison">{{
                __('No outlet traded through both periods.')
            }}</span>
            <span v-else>{{ __('No comparison period.') }}</span>
        </p>

        <AllOutletsPanel :sales="sales" :operations="operations" />
    </div>
</template>
