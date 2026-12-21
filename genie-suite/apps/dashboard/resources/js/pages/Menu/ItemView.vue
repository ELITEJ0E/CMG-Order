<script setup lang="ts">
import ItemSummary from '@/components/detail/ItemSummary.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import { index as allItems } from '@/routes/menu/items';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type { ItemSummaryProps } from '@/types/detail';
import type { MenuItemData } from '@/types/generated/Menu';

/**
 * Menu Item Details (IA v0.3, hi-fi v0.1): the item's summary, the same as
 * its Preview, under the page's filters. The top bar's back arrow goes to the
 * previous page, else All Items (the prototype's `#all-items`).
 */
defineProps<
    ItemSummaryProps & {
        filters: DashboardFilterState;
        filterOptions: DashboardFilterOptions;
        tenantId?: number | null;
    }
>();

defineOptions({
    layout: (pageProps: { item: MenuItemData }) => ({
        title: pageProps.item.name,
        subtitle: 'Menu Item Details',
        back: allItems.url(),
    }),
});
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters />

        <ItemSummary
            :item="item"
            :metrics="metrics"
            :unit-economics="unitEconomics"
            :mix="mix"
            :group="group"
            :filters="filters"
        />
    </div>
</template>
