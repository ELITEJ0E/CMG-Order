<script setup lang="ts">
import { IconAlertTriangle, IconCircleCheck, IconInfoCircle } from '@tabler/icons-vue';

/**
 * A note under a view section (CDP prototype v1.1 `shell.js` `BK.note`): a line on the grey fill with its mark, amber
 * for a warning, green for good news.
 */
withDefaults(defineProps<{ tone?: 'info' | 'warn' | 'pos' }>(), { tone: 'info' });

const ICONS = { info: IconInfoCircle, warn: IconAlertTriangle, pos: IconCircleCheck };
</script>

<template>
    <div class="vnote" :class="`vnote--${tone}`">
        <component :is="ICONS[tone]" aria-hidden="true" />
        <div><slot /></div>
    </div>
</template>
