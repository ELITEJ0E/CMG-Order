<script setup lang="ts">
import { computed } from 'vue';
import { PanelEmpty } from '@/components/panel';
import { formatCurrency, formatPercent } from '@/lib/format';
import type { DimensionBreakdownData } from '@/types/generated/Shared';

const props = withDefaults(
    defineProps<{
        rows: DimensionBreakdownData[];
        dimensionLabel?: string;
    }>(),
    {
        dimensionLabel: 'Channel',
    },
);

const ranked = computed(() => {
    const rows = [...props.rows].sort((a, b) => b.sharePct - a.sharePct);
    const max = Math.max(...rows.map((r) => r.sharePct), 1);

    return rows.map((row) => ({
        ...row,
        sharePctDisplay: formatPercent(row.sharePct),
        widthPct: (row.sharePct / max) * 100,
        displaySales: formatCurrency(row.netSales),
        vsPrev: '—',
        vsPrevDirection: 'steady' as const,
    }));
});

const totalSales = computed(() =>
    ranked.value.reduce((sum, row) => sum + row.netSales, 0),
);
</script>

<template>
    <PanelEmpty
        v-if="rows.length === 0"
        variant="inline"
        message="No channel data for this period."
    />

    <div v-else class="midfi-rankbars">
        <p class="midfi-rb-total">
            Net sales
            <b
                >RM
                {{
                    totalSales.toLocaleString('en-MY', {
                        maximumFractionDigits: 0,
                    })
                }}</b
            >
        </p>
        <div class="midfi-rb-row midfi-rb-head">
            <span class="midfi-rb-k">{{ dimensionLabel }}</span>
            <span class="midfi-rb-track" aria-hidden="true" />
            <span class="midfi-rb-v">Sales</span>
            <span class="midfi-rb-p">% of total</span>
            <span class="midfi-rb-c">vs Prev</span>
        </div>
        <div v-for="row in ranked" :key="row.label" class="midfi-rb-row">
            <span class="midfi-rb-k">{{ row.label }}</span>
            <span class="midfi-rb-track">
                <i :style="{ width: `${row.widthPct}%` }" />
            </span>
            <span class="midfi-rb-v">{{ row.displaySales }}</span>
            <span class="midfi-rb-p">{{ row.sharePctDisplay }}</span>
            <span class="midfi-rb-c">{{ row.vsPrev }}</span>
        </div>
    </div>
</template>
