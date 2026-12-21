<script setup lang="ts">
/**
 * The reconciliation box (`.recon`, `campaign-page.js` `rc`): each row its label, then its figure; a total in bold; an
 * ROI with its percentage under it. A row may carry an action beside its label (Promotion Spend's Edit).
 */
export type CostRow = { key: string; label: string; sub?: string; value: string; percent?: string; total?: boolean };

defineProps<{ rows: CostRow[] }>();

defineSlots<{ action?: (props: { row: CostRow }) => unknown }>();
</script>

<template>
    <div class="recon">
        <div v-for="row in rows" :key="row.key" class="rc" :class="{ tot: row.total }" :data-test="`cost-${row.key}`">
            <span>
                <span class="inline-flex items-center gap-2">{{ row.label }}<slot name="action" :row="row" /></span>
                <span v-if="row.sub" class="rc-sub">{{ row.sub }}</span>
            </span>
            <b>
                {{ row.value }}
                <span v-if="row.percent" class="rpct">{{ row.percent }}</span>
            </b>
        </div>
    </div>
</template>
