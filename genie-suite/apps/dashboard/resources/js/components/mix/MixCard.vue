<script setup lang="ts">
import MixBarList from '@/components/page/MixBarList.vue';
import { Panel } from '@/components/panel';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { __ } from '@/i18n';
import { MIX_PAGES, mixPath, netSalesMixRows } from '@/lib/mix';
import type { MixLens } from '@/lib/mix';
import type { MixRowData } from '@/types/generated/Sales';

/**
 * A mix on Sales: net sales by the lens's segments, named as its page and
 * linking to it (hi-fi v1.2).
 */
defineProps<{
    lens: MixLens;
    rows: MixRowData[];
}>();

const { href } = useDashboardFilters();
</script>

<template>
    <Panel :title="__(MIX_PAGES[lens].title)" :href="href(mixPath(lens))">
        <MixBarList
            :rows="netSalesMixRows(rows)"
            :dimension-label="__(MIX_PAGES[lens].segment)"
            :value-label="__('Net Sales')"
            :row-noun="__(MIX_PAGES[lens].title)"
        />
    </Panel>
</template>
