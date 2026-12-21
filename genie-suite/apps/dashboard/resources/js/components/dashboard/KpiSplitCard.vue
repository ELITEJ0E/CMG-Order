<script setup lang="ts">
import { Card } from '@genie/ui/components/card';
import TrendDelta from '@/components/dashboard/TrendDelta.vue';
import { InfoTip } from '@/components/panel';
import { KPI_CARD_CLASS } from '@/lib/kpi-card';
import type { KpiSplitData } from '@/types/dashboard';

defineProps<{
    kpi: KpiSplitData;
}>();
</script>

<template>
    <Card data-kpi-card :class="KPI_CARD_CLASS">
        <div class="flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden">
            <div class="flex min-w-0 items-center gap-1">
                <span class="midfi-kpi-label truncate">{{ kpi.label }}</span>
                <InfoTip :tooltip="kpi.tooltip" :label="`About ${kpi.label}`" />
            </div>

            <div class="pt-1">
                <div class="midfi-kpi-value truncate tabular-nums">
                    {{ kpi.value }}
                    <span class="text-base font-medium text-(--ink3)"
                        >/ {{ kpi.total }}</span
                    >
                </div>
            </div>

            <TrendDelta :trend="kpi.trend" variant="kpi" class="pt-0.5" />

            <div
                class="my-2 flex h-2 w-full min-w-0 overflow-hidden rounded-full"
            >
                <div
                    class="h-full"
                    :style="{
                        width: `${kpi.activePercent}%`,
                        background: 'var(--bar)',
                    }"
                />
                <div
                    class="h-full"
                    :style="{
                        width: `${100 - kpi.activePercent}%`,
                        background: 'var(--bar2)',
                    }"
                />
            </div>
        </div>

        <p class="midfi-kpi-meta truncate">
            {{ kpi.subText }}
        </p>
    </Card>
</template>
