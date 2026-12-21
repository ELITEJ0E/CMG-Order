<script setup lang="ts">
import { exportCardAttributes } from '@genie/ui/lib/page-export';
import { useElementSize } from '@vueuse/core';
import { computed, nextTick, ref, watch } from 'vue';
import CardSkeleton from '@/components/dashboard/CardSkeleton.vue';
import AddCardsDrawer from '@/components/dashboard/customise/AddCardsDrawer.vue';
import CustomiseButton from '@/components/dashboard/customise/CustomiseButton.vue';
import EditBar from '@/components/dashboard/customise/EditBar.vue';
import EditBoard from '@/components/dashboard/customise/EditBoard.vue';
import { useCustomise } from '@/components/dashboard/customise/useCustomise';
import DeferredTile from '@/components/page/DeferredTile.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { cardComponents, tileSize } from '@/data/card-components';
import { __ } from '@/i18n';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type {
    DailyBriefData,
    DailyBriefDemoData,
} from '@/types/generated/Brief';
import type { CardDefinitionData, CardId } from '@/types/generated/Cards';

/**
 * My Dashboard (hi-fi v1.2): the user's layout of cards on the one card grid,
 * each drawn through `data/card-components.ts` in a `DeferredTile`. The
 * cards' figures come in deferred props, one per area (DashboardController):
 * the page merges them into one map by card id, so which request brings an
 * area is the server's call. Until its area arrives a card shows its
 * skeleton; Today's Brief comes with the page.
 *
 * Customise (HITL 47 a) edits the layout in place: the edit bar pins over
 * the page, and a scaled board of blocks stands in for the cards, which stay
 * mounted, hidden, so Done or Cancel shows them again without reloading.

 */

/** A deferred area prop: that area's cards' figures, keyed by card id. */
type AreaCards = Partial<Record<CardId, unknown>>;

const props = defineProps<{
    /** The card ids on the board, in order. */
    layout: CardId[];
    /** The standard board, which Reset to Default puts back. */
    standardBoard: CardId[];
    /** The grid cells a layout may fill. */
    cellLimit: number;
    /** The cards the Tenant's plan offers, keyed by id, in library order. */
    library: Partial<Record<CardId, CardDefinitionData>>;
    /** Deferred, one per area on the board: undefined while loading. */
    todayCards?: AreaCards;
    salesCards?: AreaCards;
    operationsCards?: AreaCards;
    outletsCards?: AreaCards;
    menuCards?: AreaCards;
    membersCards?: AreaCards;
    rewardsCards?: AreaCards;
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
    /** The Tenant's latest Daily Business Brief; null until one is written. */
    brief: DailyBriefData | null;
    /** Today's Brief's demo controls; null unless the demo is on. */
    briefDemo: DailyBriefDemoData | null;
}>();

const { href } = useDashboardFilters();

const customise = useCustomise({
    layout: () => props.layout,
    standard: () => props.standardBoard,
});
const editing = customise.editing;

/** Add Cards, open over edit mode; Cancel and Done shut it with the mode. */
const adding = ref(false);
watch(editing, (on) => {
    if (!on) {
        adding.value = false;
    }
});

const editBoard = ref<InstanceType<typeof EditBoard> | null>(null);

/**
 * Add Cards takes the page's right 348px (the prototype's room for it). The
 * board moves over beside it, and a card can be dragged across, only when
 * what is left still holds the narrowest board the design has, the phone's
 * (360px); otherwise the drawer lies over the board. Measured on the page,
 * not the window, so a collapsed sidebar counts; which pointer may drag is
 * the gesture's own question (`carryIn`).
 */
const DRAWER_ROOM = 348;
const MIN_BOARD = 360;
const root = ref<HTMLElement | null>(null);
const { width: pageWidth } = useElementSize(root);
const beside = computed(
    () => adding.value && pageWidth.value - DRAWER_ROOM >= MIN_BOARD,
);

/** A card from Add Cards goes at the end and comes into view, outlined (HITL 52 b). */
function addCard(id: CardId): void {
    customise.add(id);
    void nextTick(() => {
        editBoard.value?.reveal(id);
        editBoard.value?.flash(id, 1600);
    });
}

/** The live grid's wrapper; the edit board measures the grid in it. */
const live = ref<HTMLElement | null>(null);
const grid = computed(
    () => (live.value?.firstElementChild as HTMLElement | null) ?? null,
);

/** Every card's figures by id; a card still loading has none. */
const figures = computed<AreaCards>(() => ({
    ...props.todayCards,
    ...props.salesCards,
    ...props.operationsCards,
    ...props.outletsCards,
    ...props.menuCards,
    ...props.membersCards,
    ...props.rewardsCards,
    'today.brief': props.brief,
}));

/** The layout's cards the plan offers and this page can draw, in order. */
const board = computed(() =>
    customise.board.value.flatMap((id) => {
        const definition = props.library[id];
        const entry = cardComponents[id];

        return definition && entry ? [{ id, definition, entry }] : [];
    }),
);
</script>

<template>
    <div ref="root" data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters />

        <CustomiseButton v-if="!editing" @open="customise.start()" />

        <EditBar
            v-if="editing"
            class="my-1"
            :class="{ 'dashboard-edit--beside': beside }"
            @add="adding = true"
            @reset="customise.reset()"
            @cancel="customise.cancel()"
            @done="customise.done()"
        />

        <EditBoard
            v-if="editing"
            ref="editBoard"
            :class="{ 'dashboard-edit--beside': beside }"
            :cards="customise.draft.value"
            :library="library"
            :grid="grid"
            :cell-limit="cellLimit"
            @move="customise.move"
            @remove="customise.remove"
            @add="customise.add"
        />

        <AddCardsDrawer
            v-if="editing && adding"
            :library="library"
            :board="customise.draft.value"
            :cell-limit="cellLimit"
            :carry="beside"
            @add="addCard"
            @remove="customise.remove"
            @carry="(id, event) => editBoard?.carryIn(id, event)"
            @close="adding = false"
        />

        <div
            ref="live"
            class="dashboard-live"
            :class="{ 'dashboard-live--hidden': editing }"
            :aria-hidden="editing || undefined"
            :inert="editing || undefined"
        >
            <TileGrid>
                <DeferredTile
                    v-for="card in board"
                    :key="card.id"
                    :size="tileSize(card.definition)"
                    :value="figures[card.id]"
                    v-bind="exportCardAttributes(__(card.definition.title))"
                >
                    <template #default="{ value, filters: loadedUnder }">
                        <component
                            :is="card.entry.component"
                            v-bind="
                                card.entry.props(value, {
                                    filters: loadedUnder,
                                    href,
                                    briefDemo,
                                })
                            "
                        />
                    </template>
                    <template #fallback>
                        <CardSkeleton
                            :kind="card.entry.skeleton"
                            :title="__(card.definition.title)"
                        />
                    </template>
                </DeferredTile>
            </TileGrid>
        </div>
    </div>
</template>

<style scoped>
/* Add Cards' drawer sits over the page's right; the edit bar and board make room for it (`beside`). */
.dashboard-edit--beside {
    margin-right: 348px;
}

/*
 * My Dashboard's grid flows `row dense`, as the prototype's .bz-dgrid does
 * (card-registry.md, A saved layout): a later card fills a gap an earlier
 * wide one left, so the order of the cards is the whole layout and the edit
 * board's pack() draws exactly what Done shows. Other pages' grids keep the
 * plain flow.
 */
.dashboard-live > :deep(.tile-grid) {
    grid-auto-flow: row dense;
}

/* Hidden under the edit board but kept laid out, so the board can measure it. */
.dashboard-live--hidden {
    height: 0;
    overflow: hidden;
    visibility: hidden;
}
</style>
