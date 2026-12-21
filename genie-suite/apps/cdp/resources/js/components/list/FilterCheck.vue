<script setup lang="ts">
import { IconCheck } from '@tabler/icons-vue';

/**
 * A checkbox row in a filter popover (the design system's `.bz-chkrow`; the Dashboard's FilterCheck): the whole row is
 * the checkbox, with a 17px box that is ticked, part ticked or empty.
 */
defineProps<{
    checked: boolean | 'mixed';
    /** Nothing more can be ticked, such as Compare vouchers' four picks. */
    disabled?: boolean;
}>();

defineEmits<{
    toggle: [];
}>();
</script>

<template>
    <button type="button" role="checkbox" class="filter-chkrow" :aria-checked="checked" :disabled="disabled" @click="$emit('toggle')">
        <span class="filter-chk" aria-hidden="true">
            <IconCheck />
            <i />
        </span>
        <slot />
    </button>
</template>
