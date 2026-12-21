<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { ref, watch } from 'vue';
import AllItemsPanel from '@/components/menu/AllItemsPanel.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import type { AllItemsView } from '@/lib/all-items';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type { MenuLedgerRowData, MenuQuadrant } from '@/types/generated/Menu';

/**
 * All Items (hi-fi v1.2): every item in one table (AllItemsPanel). The view
 * and the search are the page's query, kept in the address as they change
 * (without a request), so Back, a reload and a link open the same list.
 */
const props = defineProps<{
    view: AllItemsView;
    search: string;
    items: MenuLedgerRowData[];
    categories: MenuLedgerRowData[];
    subcategories: MenuLedgerRowData[];
    /** Each item's Menu Engineering group against the whole menu, by key. */
    groups: Partial<Record<string, MenuQuadrant>>;
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

defineOptions({
    // Never `{}`: Inertia reads an empty object as no named layouts and
    // renders the page without AppLayout, so without the sidebar.
    layout: { title: undefined },
});

const view = ref<AllItemsView>(props.view);
const search = ref(props.search);

watch(
    () => props.view,
    (next) => (view.value = next),
);
watch(
    () => props.search,
    (next) => (search.value = next),
);

/** The view and the search into the address, without a request. */
const page = usePage();

function keepInUrl() {
    const url = new URL(page.url, window.location.origin);
    const words = search.value.trim();

    if (view.value === 'category') {
        url.searchParams.delete('view');
    } else {
        url.searchParams.set('view', view.value);
    }

    if (words === '') {
        url.searchParams.delete('q');
    } else {
        url.searchParams.set('q', words);
    }

    const next = `${url.pathname}${url.search}${url.hash}`;

    if (next !== page.url) {
        router.replace({
            url: next,
            preserveState: true,
            preserveScroll: true,
        });
    }
}

watch(view, keepInUrl);
watchDebounced(search, keepInUrl, { debounce: 300 });
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters />

        <AllItemsPanel
            v-model:view="view"
            v-model:search="search"
            :items="items"
            :categories="categories"
            :subcategories="subcategories"
            :groups="groups"
        />
    </div>
</template>
