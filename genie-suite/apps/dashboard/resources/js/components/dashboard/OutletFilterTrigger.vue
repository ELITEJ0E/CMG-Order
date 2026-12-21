<script setup lang="ts">
import { cn } from '@genie/ui/lib/utils';
import { IconChevronDown, IconChevronUp, IconMapPin } from '@tabler/icons-vue';

defineProps<{
    isFiltered?: boolean;
    isOpen?: boolean;
    selectedCount?: number;
    totalCount?: number;
}>();

const emit = defineEmits<{
    open: [];
}>();
</script>

<template>
    <button
        type="button"
        :aria-expanded="isOpen"
        :class="cn('fpill', isFiltered && 'is-filtered')"
        @click="emit('open')"
    >
        <span class="fico">
            <IconMapPin aria-hidden="true" />
        </span>
        <b v-if="isFiltered">{{ selectedCount }} outlets</b>
        <b v-else-if="totalCount">All ({{ totalCount }})</b>
        <b v-else>All outlets</b>
        <IconChevronUp v-if="isOpen" class="fchv" aria-hidden="true" />
        <IconChevronDown v-else class="fchv" aria-hidden="true" />
    </button>
</template>
