import { computed, ref, watch } from 'vue';
import type { Ref } from 'vue';
import { groupOutletsByRegion } from '@/lib/outlet-regions';
import type {
    DashboardFilterOption,
    OutletRegionGroup,
} from '@/types/dashboard';

export type OutletSelectionMap = Record<string, boolean>;

export interface RegionSelectionState {
    checked: boolean;
    indeterminate: boolean;
    selectedCount: number;
    totalCount: number;
}

function buildSelectionMap(
    outlets: DashboardFilterOption[],
    selectedIds: string[],
): OutletSelectionMap {
    const isAllSelected = selectedIds.length === 0;
    const map: OutletSelectionMap = {};

    for (const outlet of outlets) {
        map[outlet.id] = isAllSelected || selectedIds.includes(outlet.id);
    }

    return map;
}

export function buildTriggerLabel(
    selectedIds: string[],
    groups: OutletRegionGroup[],
): string {
    const total = groups.reduce(
        (count, group) => count + group.outlets.length,
        0,
    );

    if (total === 0) {
        return 'All outlets';
    }

    const isAllSelected =
        selectedIds.length === 0 || selectedIds.length === total;

    if (isAllSelected) {
        return `All (${total})`;
    }

    const selectedSet = new Set(selectedIds);
    const fullySelectedRegions = groups.filter(
        (group) =>
            group.outlets.length > 0 &&
            group.outlets.every((outlet) => selectedSet.has(outlet.id)),
    );

    const selectedCount = selectedIds.length;
    const onlyFullRegions =
        fullySelectedRegions.reduce(
            (count, group) => count + group.outlets.length,
            0,
        ) === selectedCount;

    if (fullySelectedRegions.length === 1 && onlyFullRegions) {
        return fullySelectedRegions[0]!.region;
    }

    if (fullySelectedRegions.length > 1 && onlyFullRegions) {
        return `${fullySelectedRegions.length} regions`;
    }

    return selectedCount === 1 ? '1 outlet' : `${selectedCount} outlets`;
}

export function selectionMapToIds(selection: OutletSelectionMap): string[] {
    return Object.entries(selection)
        .filter(([, isSelected]) => isSelected)
        .map(([id]) => id);
}

export function useOutletFilterSelection(
    outlets: Ref<DashboardFilterOption[]>,
    appliedIds: Ref<string[]>,
) {
    const isOpen = ref(false);
    const searchQuery = ref('');
    const activeRegion = ref<string | null>(null);
    const draftSelection = ref<OutletSelectionMap>({});

    const groups = computed(() => groupOutletsByRegion(outlets.value));
    const allOutlets = computed(() =>
        groups.value.flatMap((group) => group.outlets),
    );

    const appliedSelection = computed(() =>
        buildSelectionMap(allOutlets.value, appliedIds.value),
    );

    const triggerLabel = computed(() =>
        buildTriggerLabel(appliedIds.value, groups.value),
    );

    const isFiltered = computed(() => {
        const total = allOutlets.value.length;

        return appliedIds.value.length > 0 && appliedIds.value.length < total;
    });

    const searchResults = computed(() => {
        const query = searchQuery.value.trim().toLowerCase();

        if (!query) {
            return [];
        }

        return allOutlets.value.filter((outlet) =>
            outlet.label.toLowerCase().includes(query),
        );
    });

    const isSearchMode = computed(() => searchQuery.value.trim().length > 0);

    const selectedCount = computed(
        () => Object.values(draftSelection.value).filter(Boolean).length,
    );

    const isAllDraftSelected = computed(() => {
        const total = allOutlets.value.length;

        return total > 0 && selectedCount.value === total;
    });

    const isNoneDraftSelected = computed(() => selectedCount.value === 0);

    const activeRegionOutlets = computed(() => {
        if (!activeRegion.value) {
            return [];
        }

        return (
            groups.value.find((group) => group.region === activeRegion.value)
                ?.outlets ?? []
        );
    });

    function regionState(region: string): RegionSelectionState {
        const regionOutlets =
            groups.value.find((group) => group.region === region)?.outlets ??
            [];
        const selectedInRegion = regionOutlets.filter(
            (outlet) => draftSelection.value[outlet.id],
        ).length;
        const totalCount = regionOutlets.length;

        return {
            checked: totalCount > 0 && selectedInRegion === totalCount,
            indeterminate:
                selectedInRegion > 0 && selectedInRegion < totalCount,
            selectedCount: selectedInRegion,
            totalCount,
        };
    }

    function initializeDraft() {
        draftSelection.value = { ...appliedSelection.value };
        searchQuery.value = '';
        activeRegion.value = groups.value[0]?.region ?? null;
    }

    function openModal() {
        initializeDraft();
        isOpen.value = true;
    }

    function closeModal() {
        isOpen.value = false;
    }

    function toggleOutlet(outletId: string) {
        draftSelection.value = {
            ...draftSelection.value,
            [outletId]: !draftSelection.value[outletId],
        };
    }

    function toggleRegion(region: string) {
        const regionOutlets =
            groups.value.find((group) => group.region === region)?.outlets ??
            [];
        const state = regionState(region);
        const nextValue = !state.checked;

        const nextSelection = { ...draftSelection.value };

        for (const outlet of regionOutlets) {
            nextSelection[outlet.id] = nextValue;
        }

        draftSelection.value = nextSelection;
    }

    function toggleSelectAll() {
        const nextValue = !isAllDraftSelected.value;
        const nextSelection: OutletSelectionMap = {};

        for (const outlet of allOutlets.value) {
            nextSelection[outlet.id] = nextValue;
        }

        draftSelection.value = nextSelection;
    }

    function setActiveRegion(region: string) {
        activeRegion.value = region;
    }

    function clearSearch() {
        searchQuery.value = '';
    }

    function applySelection(): string[] {
        const selectedIds = selectionMapToIds(draftSelection.value);
        const total = allOutlets.value.length;

        closeModal();

        if (selectedIds.length === 0 || selectedIds.length === total) {
            return [];
        }

        return selectedIds;
    }

    function clearAppliedSelection(): string[] {
        return [];
    }

    watch(isOpen, (open) => {
        if (open) {
            initializeDraft();
        }
    });

    watch(groups, () => {
        if (!activeRegion.value && groups.value[0]) {
            activeRegion.value = groups.value[0].region;
        }
    });

    return {
        isOpen,
        searchQuery,
        activeRegion,
        draftSelection,
        groups,
        allOutlets,
        triggerLabel,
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
        clearAppliedSelection,
    };
}
