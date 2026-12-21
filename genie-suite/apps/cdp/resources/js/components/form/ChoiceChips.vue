<script setup lang="ts" generic="T extends string">
import { IconCheck } from '@tabler/icons-vue';

/**
 * Some of a few choices (the Pattern Kit's `.mpills` of small `.mchip`s): each a chip with a tick box, pressed while
 * chosen. The model keeps the choices in the options' order, so the same choice is always the same value.
 */
const props = defineProps<{
    options: { value: T; label: string }[];
    /** Names the group for assistive tech, as the chips have no label of their own. */
    label: string;
    invalid?: boolean;
    /** Each chip's `data-test` is this and its value. */
    testId?: string;
}>();

const model = defineModel<T[]>({ required: true });

function toggle(value: T): void {
    const chosen = model.value.includes(value) ? model.value.filter((each) => each !== value) : [...model.value, value];
    // Choices that are not options (one the Tenant no longer has) stay as they were, after the options.
    const offered = props.options.map((option) => option.value);
    model.value = [...offered.filter((each) => chosen.includes(each)), ...chosen.filter((each) => !offered.includes(each))];
}
</script>

<template>
    <div class="mpills" :class="{ 'is-bad': invalid }" role="group" :aria-label="label" :data-test="testId">
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            class="mchip"
            :class="{ on: model.includes(option.value) }"
            :aria-pressed="model.includes(option.value)"
            :data-test="testId ? `${testId}-${option.value}` : undefined"
            @click="toggle(option.value)"
        >
            <span class="mchip-box" aria-hidden="true"><IconCheck v-if="model.includes(option.value)" :size="11" :stroke-width="2.8" /></span>
            <b>{{ option.label }}</b>
        </button>
    </div>
</template>
