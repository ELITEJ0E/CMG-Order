<script setup lang="ts">
import { IconArrowRight, IconX } from '@tabler/icons-vue';
import { __ } from '@/i18n';
import type { AnswerFollowUpData } from '@/types/generated/Ask';

/**
 * The either/or question Beely offers after a card (the guidelines'
 * Follow-up): a quieter reply under it, two compact choices and ×. A choice
 * is asked as the next question. Once anything follows, the choices dim and
 * × goes: the one taken stays marked.
 */
defineProps<{
    followUp: AnswerFollowUpData;
    open: boolean;
    chosen: string | null;
    /** True while a question can't be sent (Beely is replying). */
    disabled: boolean;
}>();

defineEmits<{
    choose: [option: string];
    dismiss: [];
}>();
</script>

<template>
    <div class="ask-fu" :class="{ 'ask-fu--done': !open }">
        <div class="ask-fu-head">
            <p class="ask-fu-q">{{ followUp.question }}</p>
            <button
                v-if="open"
                type="button"
                class="ask-fu-x"
                :aria-label="__('Close this question')"
                @click="$emit('dismiss')"
            >
                <IconX aria-hidden="true" />
            </button>
        </div>
        <div class="ask-fu-choices">
            <button
                v-for="option in followUp.options"
                :key="option"
                type="button"
                class="ask-fu-choice"
                :class="{
                    'ask-fu-choice--on': !open && option === chosen,
                    'ask-fu-choice--off': !open && option !== chosen,
                }"
                :disabled="!open || disabled"
                :aria-pressed="open ? undefined : option === chosen"
                @click="$emit('choose', option)"
            >
                {{ option }}
                <IconArrowRight class="ask-fu-arrow" aria-hidden="true" />
            </button>
        </div>
    </div>
</template>
