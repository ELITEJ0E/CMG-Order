<script setup lang="ts">
import { computed, ref, shallowRef } from 'vue';
import DashboardKpiCard from '@/components/dashboard/DashboardKpiCard.vue';
import DashboardSectionTabs from '@/components/dashboard/DashboardSectionTabs.vue';
import DomainPanelContent from '@/components/dashboard/domain/DomainPanelContent.vue';
import { Panel } from '@/components/panel';
import { useKpiHeadSync } from '@/composables/useKpiHeadSync';
import { useMidfiTipFlip } from '@/composables/useMidfiTipFlip';
import { buildDomainPageData, resolveDomainKpis } from '@/lib/domain-kpis';
import type { DomainPageConfig, DomainPageProps } from '@/types/domain-pages';

const props = defineProps<DomainPageProps & { config: DomainPageConfig }>();

const pageData = computed(() => buildDomainPageData(props));

const activeTabId = shallowRef(props.config.tabs[0]?.id ?? '');

const activeTab = computed(
    () =>
        props.config.tabs.find((tab) => tab.id === activeTabId.value) ??
        props.config.tabs[0],
);

const kpis = computed(() =>
    resolveDomainKpis(
        activeTab.value?.kpis ?? [],
        pageData.value,
        props.filters,
    ),
);

const kpiGridRef = ref<HTMLElement | null>(null);
const { onTipMouseOver } = useMidfiTipFlip();
useKpiHeadSync(kpiGridRef, [
    () => props.filters.period,
    () => props.filters.startDate,
    () => props.filters.endDate,
    () => kpis.value.map((kpi) => `${kpi.id}:${kpi.label}`).join('|'),
]);

const gridClass = (columns: 1 | 2 | 3) => {
    if (columns === 3) {
        return 'grid grid-cols-1 gap-3 xl:grid-cols-3';
    }

    if (columns === 2) {
        return 'grid grid-cols-1 gap-3 lg:grid-cols-2';
    }

    return 'grid grid-cols-1 gap-3';
};
</script>

<template>
    <div
        data-dashboard
        class="flex min-w-0 flex-col gap-3"
        @mouseover="onTipMouseOver"
    >
        <DashboardSectionTabs v-model="activeTabId" :tabs="config.tabs" />

        <div
            v-if="kpis.length"
            ref="kpiGridRef"
            class="grid w-full grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4 2xl:grid-cols-4 [&>*]:w-full [&>*]:min-w-0"
            :class="kpis.length > 6 ? 'lg:grid-cols-3' : ''"
        >
            <DashboardKpiCard
                v-for="kpi in kpis"
                :key="kpi.id"
                kind="spark"
                :label="kpi.label"
                :tooltip="kpi.tooltip"
                :is-empty="kpi.isEmpty"
                :empty-message="kpi.emptyMessage"
                :spark="kpi"
            />
        </div>

        <div class="flex flex-col gap-3">
            <div
                v-for="(panelRow, rowIndex) in activeTab?.rows ?? []"
                :key="`${activeTabId}-${rowIndex}`"
                :class="gridClass(panelRow.columns)"
            >
                <Panel
                    v-for="panelDef in panelRow.panels"
                    :key="panelDef.id"
                    :title="panelDef.title"
                    :subtitle="panelDef.subtitle"
                    :tooltip="panelDef.tooltip"
                >
                    <DomainPanelContent
                        :panel="panelDef"
                        :page-data="pageData"
                        :filters="filters"
                    />
                </Panel>
            </div>
        </div>
    </div>
</template>
