<script setup lang="ts">
import { Button } from '@genie/ui/components/button';
import { Checkbox } from '@genie/ui/components/checkbox';
import { Dialog, DialogOverlay } from '@genie/ui/components/dialog';
import { cn } from '@genie/ui/lib/utils';
import { IconChevronRight, IconSearch, IconX } from '@tabler/icons-vue';
import type { CheckboxCheckedState } from 'reka-ui';
import { DialogContent, DialogPortal } from 'reka-ui';
import { computed } from 'vue';
import type {
    OutletSelectionMap,
    RegionSelectionState,
} from '@/composables/useOutletFilterSelection';
import { getOutletRegion } from '@/lib/outlet-regions';
import type { DashboardFilterOption } from '@/types/dashboard';

const props = defineProps<{
    open: boolean;
    searchQuery: string;
    groups: { region: string; outlets: DashboardFilterOption[] }[];
    draftSelection: OutletSelectionMap;
    activeRegion: string | null;
    activeRegionOutlets: DashboardFilterOption[];
    searchResults: DashboardFilterOption[];
    isSearchMode: boolean;
    selectedCount: number;
    isAllDraftSelected: boolean;
    isNoneDraftSelected: boolean;
    regionState: (region: string) => RegionSelectionState;
}>();

const emit = defineEmits<{
    'update:open': [boolean];
    'update:searchQuery': [string];
    apply: [];
    cancel: [];
    clearSearch: [];
    setActiveRegion: [string];
    toggleOutlet: [string];
    toggleRegion: [string];
    toggleSelectAll: [];
}>();

const selectAllState = computed((): CheckboxCheckedState => {
    if (props.isAllDraftSelected) {
        return true;
    }

    if (props.isNoneDraftSelected) {
        return false;
    }

    return 'indeterminate';
});

function regionCheckedState(region: string): CheckboxCheckedState {
    const state = props.regionState(region);

    if (state.checked) {
        return true;
    }

    if (state.indeterminate) {
        return 'indeterminate';
    }

    return false;
}

function isOutletSelected(outletId: string): boolean {
    return Boolean(props.draftSelection[outletId]);
}

function isRegionActive(region: string): boolean {
    return props.activeRegion === region;
}

function handleOpenChange(value: boolean) {
    emit('update:open', value);

    if (!value) {
        emit('cancel');
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="handleOpenChange">
        <DialogPortal>
            <DialogOverlay
                data-dashboard-overlay
                class="fixed inset-0 z-50 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0"
            />
            <DialogContent
                data-dashboard-modal
                :class="
                    cn(
                        'data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95',
                        'duration-base fixed top-1/2 left-1/2 z-50 flex h-[520px] max-h-[88vh] w-[640px] max-w-[94vw] -translate-x-1/2 -translate-y-1/2 flex-col overflow-hidden rounded-lg border bg-background p-0 shadow-2xl outline-none',
                    )
                "
            >
                <div
                    class="flex items-center justify-between border-b border-border px-5 py-4"
                >
                    <h3 class="text-base font-bold text-(--ink)">
                        Select outlets
                    </h3>
                    <button
                        type="button"
                        class="flex size-7 shrink-0 items-center justify-center rounded-md text-(--ink3) transition-colors hover:text-(--ink)"
                        aria-label="Close"
                        @click="emit('cancel')"
                    >
                        <IconX class="size-3.5" stroke-width="1.5" />
                    </button>
                </div>

                <div class="border-b border-border px-5 py-4">
                    <label
                        class="flex h-9 items-center gap-2 rounded-md border border-border bg-card px-3"
                    >
                        <IconSearch
                            class="size-3.5 shrink-0 text-(--ink3)"
                            stroke-width="1.5"
                        />
                        <input
                            :value="searchQuery"
                            type="search"
                            placeholder="Search outlets by name…"
                            class="min-w-0 flex-1 bg-transparent text-sm text-(--ink) outline-none placeholder:text-(--ink3)"
                            @input="
                                emit(
                                    'update:searchQuery',
                                    ($event.target as HTMLInputElement).value,
                                )
                            "
                        />
                    </label>
                </div>

                <div class="flex min-h-0 flex-1 flex-col">
                    <template v-if="isSearchMode">
                        <div
                            class="flex items-center gap-3 border-b border-border px-5 py-3"
                        >
                            <button
                                type="button"
                                class="text-sm font-bold text-primary"
                                @click="emit('clearSearch')"
                            >
                                ‹ Back to categories
                            </button>
                            <span class="text-sm text-(--ink3)">
                                {{ searchResults.length }} result{{
                                    searchResults.length === 1 ? '' : 's'
                                }}
                            </span>
                        </div>

                        <div
                            v-if="searchResults.length === 0"
                            class="flex flex-1 flex-col items-center justify-center px-6 py-10 text-center text-sm leading-relaxed text-(--ink3)"
                        >
                            <div
                                class="mb-4 grid size-[66px] place-items-center rounded-lg bg-primary/10 text-[28px] text-primary"
                            >
                                ⌕
                            </div>
                            <b class="mb-1.5 block text-base text-(--ink)"
                                >No outlets found</b
                            >
                            <p>
                                We couldn’t find any outlets matching “{{
                                    searchQuery
                                }}”.
                                <br />
                                Check the spelling or try a different name.
                            </p>
                            <Button
                                variant="outline"
                                class="mt-4 rounded-md"
                                @click="emit('clearSearch')"
                            >
                                Clear search
                            </Button>
                        </div>

                        <div
                            v-else
                            class="flex flex-1 flex-col gap-2 overflow-y-auto p-3"
                        >
                            <button
                                v-for="outlet in searchResults"
                                :key="outlet.id"
                                type="button"
                                class="flex w-full items-center gap-3 rounded-md px-5 py-3 text-left text-sm transition-colors hover:bg-surface-default"
                                @click="emit('toggleOutlet', outlet.id)"
                            >
                                <Checkbox
                                    :model-value="isOutletSelected(outlet.id)"
                                    class="pointer-events-none"
                                />
                                <div>
                                    <div>{{ outlet.label }}</div>
                                    <div class="text-xs text-(--ink3)">
                                        {{ getOutletRegion(outlet) }}
                                    </div>
                                </div>
                            </button>
                        </div>
                    </template>

                    <template v-else>
                        <button
                            type="button"
                            class="flex items-center gap-3 px-5 py-2 text-left text-sm font-bold"
                            @click="emit('toggleSelectAll')"
                        >
                            <Checkbox
                                :model-value="selectAllState"
                                class="pointer-events-none"
                            />
                            Select all
                        </button>

                        <div class="flex min-h-0 flex-1">
                            <div
                                class="flex w-[224px] shrink-0 flex-col gap-2 overflow-y-auto border-r border-border p-3"
                            >
                                <button
                                    v-for="group in groups"
                                    :key="group.region"
                                    type="button"
                                    :class="
                                        cn(
                                            'flex w-full items-center gap-2 rounded-md px-3 py-[9px] text-left transition-colors',
                                            isRegionActive(group.region)
                                                ? 'bg-primary/10 text-primary'
                                                : 'hover:bg-surface-default',
                                        )
                                    "
                                    @click="
                                        emit('setActiveRegion', group.region)
                                    "
                                >
                                    <span
                                        class="grid size-6 shrink-0 place-items-center rounded-sm"
                                        @click.stop="
                                            emit('toggleRegion', group.region)
                                        "
                                    >
                                        <Checkbox
                                            :model-value="
                                                regionCheckedState(group.region)
                                            "
                                            class="pointer-events-none"
                                        />
                                    </span>
                                    <span
                                        :class="
                                            cn(
                                                'flex-1 text-sm',
                                                isRegionActive(group.region)
                                                    ? 'font-bold text-primary'
                                                    : 'font-normal text-(--ink)',
                                            )
                                        "
                                    >
                                        {{ group.region }}
                                    </span>
                                    <span
                                        :class="
                                            cn(
                                                'text-xs whitespace-nowrap',
                                                isRegionActive(group.region)
                                                    ? 'font-bold text-primary'
                                                    : 'font-normal text-(--ink3)',
                                            )
                                        "
                                    >
                                        {{
                                            regionState(group.region)
                                                .selectedCount
                                        }}/{{
                                            regionState(group.region).totalCount
                                        }}
                                    </span>
                                    <IconChevronRight
                                        class="size-3 shrink-0"
                                        :class="
                                            isRegionActive(group.region)
                                                ? 'text-primary'
                                                : 'text-(--ink)'
                                        "
                                        stroke-width="1.5"
                                    />
                                </button>
                            </div>

                            <div
                                class="flex min-w-0 flex-1 flex-col gap-2 overflow-y-auto p-3"
                            >
                                <button
                                    v-for="outlet in activeRegionOutlets"
                                    :key="outlet.id"
                                    type="button"
                                    class="flex w-full items-center gap-3 rounded-md px-5 py-3 text-left text-sm transition-colors hover:bg-surface-default"
                                    @click="emit('toggleOutlet', outlet.id)"
                                >
                                    <Checkbox
                                        :model-value="
                                            isOutletSelected(outlet.id)
                                        "
                                        class="pointer-events-none"
                                    />
                                    <span>{{ outlet.label }}</span>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <div
                    class="flex items-center justify-between border-t border-border px-5 py-4"
                >
                    <Button
                        variant="ghost"
                        class="h-[33px] rounded-md px-4 text-sm font-bold"
                        @click="emit('cancel')"
                    >
                        Cancel
                    </Button>
                    <div class="flex items-center gap-3">
                        <span class="text-sm text-(--ink3)">
                            {{ selectedCount }} selected
                        </span>
                        <Button
                            class="h-[33px] rounded-md px-4 text-sm font-bold"
                            :disabled="selectedCount === 0"
                            @click="emit('apply')"
                        >
                            Apply
                        </Button>
                    </div>
                </div>
            </DialogContent>
        </DialogPortal>
    </Dialog>
</template>
