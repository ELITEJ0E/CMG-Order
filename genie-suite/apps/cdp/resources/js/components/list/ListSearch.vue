<script setup lang="ts">
import { IconSearch, IconX } from '@tabler/icons-vue';
import { onBeforeUnmount, ref, watch } from 'vue';
import { __ } from '@/i18n';

/**
 * A list's search box (the design system's `.wt-search`): the words go to the server a moment after typing stops,
 * or at once on Enter or clearing.
 */
const props = defineProps<{
    modelValue: string;
    placeholder: string;
}>();

const emit = defineEmits<{ 'update:modelValue': [words: string] }>();

const words = ref(props.modelValue);
let timer: ReturnType<typeof setTimeout> | undefined;

// Back from the server (a link, the way back): the box shows what the list is searched by.
watch(
    () => props.modelValue,
    (value) => {
        if (value !== words.value.trim()) {
            words.value = value;
        }
    },
);

function send(): void {
    clearTimeout(timer);

    if (words.value.trim() !== props.modelValue) {
        emit('update:modelValue', words.value.trim());
    }
}

function typed(): void {
    clearTimeout(timer);
    timer = setTimeout(send, 350);
}

function clear(): void {
    words.value = '';
    send();
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <label class="wt-search">
        <IconSearch class="wt-search-icon" aria-hidden="true" />
        <input
            v-model="words"
            type="search"
            class="wt-search-input"
            maxlength="100"
            :placeholder="placeholder"
            :aria-label="placeholder"
            data-test="list-search"
            @input="typed"
            @keydown.enter.prevent="send"
        />
        <button v-if="words" type="button" class="wt-search-clear" :aria-label="__('Clear search')" @click="clear">
            <IconX aria-hidden="true" />
        </button>
    </label>
</template>
