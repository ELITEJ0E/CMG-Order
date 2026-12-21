<script setup lang="ts">
import { computed } from 'vue';
import PanelPendingMart from '@/components/dashboard/PanelPendingMart.vue';
import type { DashboardFilterState } from '@/types/dashboard';
import type { DomainPageData, DomainPanelDef } from '@/types/domain-pages';

const props = defineProps<{
    panel: DomainPanelDef;
    pageData: DomainPageData;
    filters: DashboardFilterState;
}>();

const resolved = computed(() => {
    const render = props.panel.render;

    if (!render) {
        return null;
    }

    const rendered = render.props({
        panel: props.panel,
        pageData: props.pageData,
        filters: props.filters,
    });

    if (rendered === null) {
        return null;
    }

    return { component: render.component, componentProps: rendered };
});
</script>

<template>
    <component
        :is="resolved.component"
        v-if="resolved"
        v-bind="resolved.componentProps"
    />
    <PanelPendingMart v-else :missing-mart="panel.missingMart" />
</template>
