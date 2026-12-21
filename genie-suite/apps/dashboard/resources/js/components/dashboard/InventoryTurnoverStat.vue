<script setup lang="ts">
import type { InventoryTurnoverData } from '@/types/domain-pages';

defineProps<{
    data: InventoryTurnoverData;
}>();
</script>

<template>
    <div class="flex h-full flex-col justify-center gap-2">
        <span class="midfi-kpi-label">Turnover ratio</span>
        <span class="midfi-kpi-value tabular-nums"
            >{{ data.turnoverRatio.toFixed(2) }}x</span
        >
        <p class="midfi-kpi-meta">
            RM
            {{
                data.cogs.toLocaleString('en-MY', { maximumFractionDigits: 0 })
            }}
            cost of goods used against an average stock value of RM
            {{
                data.avgStockValue.toLocaleString('en-MY', {
                    maximumFractionDigits: 0,
                })
            }}
            this period.
        </p>
    </div>
</template>
