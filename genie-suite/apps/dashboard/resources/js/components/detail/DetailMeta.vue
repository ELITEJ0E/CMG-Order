<script setup lang="ts">
import type { MenuQuadrant } from '@/types/generated/Menu';

/**
 * A detail's status row (hi-fi v0.1 `.bz-dmeta`): a status pill, what the
 * record is, separated by dots, and an action at the right, such as Filter
 * Dashboard by. An item's pill is its Menu Engineering group (hi-fi v1.2),
 * on the group's tint.
 */
defineProps<{
    status?: { text: string; tone: 'ok' | 'warn' | MenuQuadrant } | null;
    parts: string[];
}>();

defineSlots<{
    action?: () => unknown;
}>();
</script>

<template>
    <div class="detail-meta">
        <p class="detail-meta-l">
            <span
                v-if="status"
                class="detail-pill"
                :class="`detail-pill--${status.tone}`"
                >{{ status.text }}</span
            >
            <span v-for="part in parts" :key="part" class="detail-meta-i">{{
                part
            }}</span>
        </p>
        <slot name="action" />
    </div>
</template>
