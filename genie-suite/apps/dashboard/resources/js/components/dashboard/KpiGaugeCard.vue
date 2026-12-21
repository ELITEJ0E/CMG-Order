<script setup lang="ts">
import { Card } from '@genie/ui/components/card';
import { cn } from '@genie/ui/lib/utils';
import GaugeMeter from '@/components/dashboard/GaugeMeter.vue';
import { InfoTip } from '@/components/panel';
import { KPI_CARD_CLASS } from '@/lib/kpi-card';
import type { KpiGaugeData } from '@/types/dashboard';

defineProps<{
    kpi: KpiGaugeData;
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
                </div>
            </div>

            <p v-if="kpi.subLabel" class="mt-1 truncate text-xs text-(--ink)">
                {{ kpi.subLabel }}
            </p>

            <GaugeMeter
                class="my-2 min-h-0 min-w-0 flex-1"
                :value="kpi.gaugeValue"
                :marker="kpi.gaugeMarker"
                :fill="kpi.gaugeFill"
            />
        </div>

        <p
            v-if="kpi.subText"
            :class="cn('midfi-kpi-meta truncate', kpi.subTextClass)"
        >
            {{ kpi.subText }}
        </p>
    </Card>
</template>
