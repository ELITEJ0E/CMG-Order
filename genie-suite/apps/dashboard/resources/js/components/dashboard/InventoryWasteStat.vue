<script setup lang="ts">
import type { InventoryWasteData } from '@/types/domain-pages';

defineProps<{
    data: InventoryWasteData;
}>();
</script>

<template>
    <div class="flex h-full flex-col justify-center gap-2">
        <span class="midfi-kpi-label">Waste this period</span>
        <span class="midfi-kpi-value tabular-nums"
            >RM
            {{
                data.wasteValue.toLocaleString('en-MY', {
                    maximumFractionDigits: 0,
                })
            }}</span
        >
        <p class="midfi-kpi-meta">
            {{ data.wastePct.toFixed(1) }}% of the current RM
            {{
                data.stockValue.toLocaleString('en-MY', {
                    maximumFractionDigits: 0,
                })
            }}
            stock value.
        </p>
    </div>
</template>
