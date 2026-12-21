<script setup lang="ts">
import { IconCheck } from '@tabler/icons-vue';

/**
 * A checkbox row in a filter popover (hi-fi v0.1 .bz-chkrow): the whole row
 * is the checkbox, with a 17px box that is ticked, part ticked or empty.
 */
defineProps<{
    checked: boolean | 'mixed';
}>();

defineEmits<{
    toggle: [];
}>();
</script>

<template>
    <button
        type="button"
        role="checkbox"
        class="filter-chkrow"
        :aria-checked="checked"
        @click="$emit('toggle')"
    >
        <span class="filter-chk" aria-hidden="true">
            <IconCheck />
            <i />
        </span>
        <slot />
    </button>
</template>
