<script setup lang="ts" generic="K extends string">
import { IconAlertCircle } from '@tabler/icons-vue';
import { __ } from '@/i18n';

/**
 * What a plan still needs, on the builder's Review (`FC.fixRows`): a row each, with its step, that opens the step.
 */
defineProps<{ fixes: { field: string; message: string; step: K }[]; steps: K[]; label: (step: K) => string }>();
const emit = defineEmits<{ go: [step: K] }>();
</script>

<template>
    <div v-if="fixes.length" class="review-box" data-test="review-fixes">
        <button v-for="fix in fixes" :key="fix.field" type="button" class="review-row row-link" :data-test="`fix-${fix.field}`" @click="emit('go', fix.step)">
            <span class="review-k">{{ label(fix.step) }}</span>
            <span class="review-miss"><IconAlertCircle :size="14" aria-hidden="true" />{{ fix.message }}</span>
            <span class="review-go">{{ __('Step :n', { n: steps.indexOf(fix.step) + 1 }) }}</span>
        </button>
    </div>
</template>
