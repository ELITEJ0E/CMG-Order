<script setup lang="ts">
import { computed } from 'vue';
import { stageColor } from '@/analytics';
import { __ } from '@/i18n';
import { stageLabel } from '@/segments';
import type { MemberStatus } from '@/types/cdp';

/**
 * A Member's status as a pill (v1.1 `stageChip`): the design system's status chip, its dot in the stage's own colour
 * from the Lifecycle Stages scale the charts use, the word in ink, since Lapsing's gold is too light to read as text.
 * A closed account (Anonymised) is muted.
 */
const props = defineProps<{
    stage: MemberStatus;
}>();

const closed = computed(() => props.stage === 'anonymised');
const dot = computed(() => (props.stage === 'anonymised' ? undefined : { '--chip-dot': stageColor(props.stage) }));
const label = computed(() => (props.stage === 'anonymised' ? __('Anonymised') : stageLabel(props.stage)));
</script>

<template>
    <span
        class="status-chip"
        :class="closed ? 'status-chip--muted' : 'status-chip--stage'"
        :style="dot"
        :data-stage="stage"
    >
        {{ label }}
    </span>
</template>
