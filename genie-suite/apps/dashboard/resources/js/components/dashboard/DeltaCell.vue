<script setup lang="ts">
import { cn } from '@genie/ui/lib/utils';
import { computed } from 'vue';
import { cellStatus, changeText } from '@/lib/change-status';
import type { Better } from '@/lib/change-status';
import type { DeltaCellValue } from '@/types/dashboard-viz';

const props = withDefaults(
    defineProps<{
        value?: string;
        direction?: DeltaCellValue['direction'];
        better?: Better;
        class?: string;
    }>(),
    {
        direction: 'steady',
        better: 'higher',
    },
);

/** Good, bad or flat by the status rule: flat within 1.0 of no change, or for a measure better neither way. */
const status = computed(() => cellStatus(props));
</script>

<template>
    <span
        v-if="value"
        :class="cn('change-pill', `change-pill--${status}`, props.class)"
    >
        <span
            v-if="status !== 'flat' && direction !== 'steady'"
            :class="['change-pill-tri', `change-pill-tri--${direction}`]"
            aria-hidden="true"
        />
        {{ changeText(value) }}
    </span>
    <span v-else :class="cn('text-(--ink4)', props.class)">—</span>
</template>
