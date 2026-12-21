<script setup lang="ts">
import { computed } from 'vue';
import type { ChangeStatus } from '@/change';
import { SPARK_HEIGHT, SPARK_WIDTH, sparkArea } from '@/kpi-spark';

/**
 * A figure's line through the period in a table row (CDP hi-fi `recency-detail.html`'s Trend column): the KPI card's
 * spark line, small, in its change's colour.
 */
const props = defineProps<{
    values: (number | null)[];
    status: ChangeStatus;
}>();

const area = computed(() => sparkArea(props.values));
</script>

<template>
    <svg v-if="area" class="trend-spark" :class="`trend-spark--${status}`" :viewBox="`0 0 ${SPARK_WIDTH} ${SPARK_HEIGHT}`" preserveAspectRatio="none" aria-hidden="true">
        <polyline :points="area.line" />
    </svg>
</template>
