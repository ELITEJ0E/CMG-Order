<script setup lang="ts" generic="T extends string | number">
import { Popover, PopoverContent } from '@genie/ui/components/popover';
import { IconCheck } from '@tabler/icons-vue';
import type { Component } from 'vue';
import { ref } from 'vue';
import FilterPill from './FilterPill.vue';

/**
 * A filter bar's pill that picks one of a few choices (the design system's filter pill and popover choices): the
 * period's presets, a Rhythm. Away from its default (`applied`) it turns Beely blue with an x that puts it back.
 */
const props = withDefaults(
    defineProps<{
        icon?: Component;
        label: string;
        options: { value: T; label: string }[];
        /** What the pill chooses: "Period", "Rhythm". */
        name: string;
        applied?: boolean;
        /** A dimension's chevron; the period's pill has none. */
        chevron?: boolean;
        title?: string;
        /** Under the choices: the dates the choice covers, where the period's pills say them (no hover text, v1.1). */
        note?: string;
        /** Each choice's `data-test` is this and its value. */
        testId?: string;
        disabled?: boolean;
        /** A card head's pick, such as Add to Compare (FilterPill's `small`). */
        small?: boolean;
    }>(),
    { icon: undefined, small: false, applied: false, chevron: false, title: undefined, note: undefined, testId: undefined, disabled: false },
);

const model = defineModel<T>({ required: true });

const emit = defineEmits<{
    clear: [];
}>();

const open = ref(false);

function choose(value: T): void {
    open.value = false;

    if (value !== model.value) {
        model.value = value;
    }
}
</script>

<template>
    <Popover v-model:open="open">
        <FilterPill :icon="icon" :label="label" :applied="props.applied" :open="open" :chevron="chevron" :title="title" :disabled="disabled" :small="small" :clear-label="name" @clear="emit('clear')" />
        <PopoverContent align="start" :side-offset="8" :collision-padding="12" class="filter-pop" :aria-label="name">
            <div class="filter-presets">
                <button
                    v-for="option in options"
                    :key="option.value"
                    type="button"
                    class="filter-opt"
                    :class="{ 'is-sel': option.value === model }"
                    :aria-pressed="option.value === model"
                    :data-test="testId ? `${testId}-${option.value}` : undefined"
                    @click="choose(option.value)"
                >
                    {{ option.label }}
                    <IconCheck class="filter-opt-tick" aria-hidden="true" />
                </button>
                <template v-if="note">
                    <span class="filter-sep" aria-hidden="true" />
                    <p class="filter-presets-note" :data-test="testId ? `${testId}-note` : undefined">{{ note }}</p>
                </template>
            </div>
        </PopoverContent>
    </Popover>
</template>
