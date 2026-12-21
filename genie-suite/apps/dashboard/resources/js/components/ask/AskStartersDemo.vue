<script setup lang="ts">
import { __ } from '@/i18n';
import type { TradingPhase } from '@/types/generated/Ask';

/**
 * Demo only (ai_engine.starters.demo): picks the time of day Ask Beely's
 * starter questions are written for, in place of the trading hours. A dashed
 * pill, as Today's Brief's demo, so it reads as no part of the design.
 */
defineProps<{
    phase: TradingPhase;
    disabled: boolean;
}>();

defineEmits<{
    pick: [phase: TradingPhase];
}>();

const phases: { id: TradingPhase; label: string }[] = [
    { id: 'before_opening', label: __('Before opening') },
    { id: 'during_trading', label: __('During trading') },
    { id: 'after_close', label: __('After close') },
];
</script>

<template>
    <div
        class="ask-demo"
        role="group"
        :aria-label="__('Demo: time of day for the starter questions')"
    >
        <span class="ask-demo-tag">{{ __('Demo') }}</span>
        <button
            v-for="each in phases"
            :key="each.id"
            type="button"
            class="ask-demo-phase"
            :aria-pressed="each.id === phase"
            :disabled="disabled"
            @click="each.id !== phase && $emit('pick', each.id)"
        >
            {{ each.label }}
        </button>
    </div>
</template>
