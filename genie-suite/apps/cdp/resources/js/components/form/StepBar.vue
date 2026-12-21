<script setup lang="ts">
import { IconArrowRight } from '@tabler/icons-vue';
import type { StepState } from '@/components/form/types';
import { __ } from '@/i18n';

/**
 * A builder's steps (CDP hi-fi v1.0 `builder-frame.js`'s bar): a sticky strip under the top bar, the steps numbered on
 * the left with arrows between them, any one a click away, and the draft's state and actions on the right. Where the
 * bar is narrow, the steps not in hand show their number only.
 */
defineProps<{ steps: { label: string; state: StepState }[]; current: number }>();
const emit = defineEmits<{ go: [index: number] }>();
</script>

<template>
    <div class="step-bar" data-test="step-bar">
        <nav class="stepper" :aria-label="__('Steps')">
            <template v-for="(step, index) in steps" :key="step.label">
                <button
                    type="button"
                    class="stp"
                    :class="index === current ? 'cur' : step.state"
                    :title="step.label"
                    :aria-label="__('Step :n: :name', { n: index + 1, name: step.label })"
                    :aria-current="index === current ? 'step' : undefined"
                    :data-test="`step-${index + 1}`"
                    @click="emit('go', index)"
                >
                    <span class="stp-n">{{ index + 1 }}</span><span class="stp-l">{{ step.label }}</span>
                </button>
                <span v-if="index < steps.length - 1" class="stp-arr" :class="{ done: step.state === 'done' && index !== current }" aria-hidden="true"><IconArrowRight :size="13" /></span>
            </template>
        </nav>
        <div class="step-bar-r"><slot /></div>
    </div>
</template>
