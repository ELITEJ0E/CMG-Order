<script setup lang="ts">
import { computed, toRef } from 'vue';
import OutletFilterModal from '@/components/dashboard/OutletFilterModal.vue';
import OutletFilterTrigger from '@/components/dashboard/OutletFilterTrigger.vue';
import { useOutletFilterSelection } from '@/composables/useOutletFilterSelection';
import type { DashboardFilterOption } from '@/types/dashboard';

const props = defineProps<{
    options: DashboardFilterOption[];
    modelValue: string[];
}>();

const emit = defineEmits<{
    'update:modelValue': [string[]];
}>();

const optionsRef = toRef(props, 'options');
const modelValueRef = toRef(props, 'modelValue');

const {
    isOpen,
    searchQuery,
    activeRegion,
    draftSelection,
    groups,
    isFiltered,
    searchResults,
    isSearchMode,
    selectedCount,
    isAllDraftSelected,
    isNoneDraftSelected,
    activeRegionOutlets,
    regionState,
    openModal,
    closeModal,
    toggleOutlet,
    toggleRegion,
    toggleSelectAll,
    setActiveRegion,
    clearSearch,
    applySelection,
} = useOutletFilterSelection(optionsRef, modelValueRef);

const appliedSelectedCount = computed(() => props.modelValue.length);

const modalOpen = computed({
    get: () => isOpen.value,
    set: (value: boolean) => {
        if (!value) {
            closeModal();
        }
    },
});

function handleApply() {
    emit('update:modelValue', applySelection());
}
</script>

<template>
    <div>
        <OutletFilterTrigger
            :is-filtered="isFiltered"
            :is-open="isOpen"
            :selected-count="appliedSelectedCount"
            :total-count="options.length"
            @open="openModal"
        />

        <OutletFilterModal
            v-model:open="modalOpen"
            v-model:search-query="searchQuery"
            :groups="groups"
            :draft-selection="draftSelection"
            :active-region="activeRegion"
            :active-region-outlets="activeRegionOutlets"
            :search-results="searchResults"
            :is-search-mode="isSearchMode"
            :selected-count="selectedCount"
            :is-all-draft-selected="isAllDraftSelected"
            :is-none-draft-selected="isNoneDraftSelected"
            :region-state="regionState"
            @apply="handleApply"
            @cancel="closeModal"
            @clear-search="clearSearch"
            @set-active-region="setActiveRegion"
            @toggle-outlet="toggleOutlet"
            @toggle-region="toggleRegion"
            @toggle-select-all="toggleSelectAll"
        />
    </div>
</template>
