<script setup lang="ts">
import {
    IconDeviceAnalytics,
    IconChartLine,
    IconChevronDown,
    IconClock,
    IconSearch,
    IconTable,
    IconX,
} from '@tabler/icons-vue';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { __ } from '@/i18n';
import type {
    CardDefinitionData,
    CardId,
    CardKind,
} from '@/types/generated/Cards';
import { cellsOf } from './board';
import type { GroupId, LibraryTab } from './library';
import { TABS, cellsUsed, libraryGroups } from './library';

/**
 * Add Cards (the prototype's `.bz-cust .u1-cp`, HITL 48 a, 51 a): the
 * library in a drawer at the right while My Dashboard is edited. Search,
 * the tabs and the folding groups narrow it; Add puts a card at the end of
 * the board and Added takes it off, so a card is never on twice. Add is off
 * on a card that wouldn't fit in the cells left (counted at the board's
 * foot, `EditBoard`). Closing it leaves edit mode
 * on. While the board shows beside it (`carry`), a card can also be
 * dragged out onto the board: with a mouse or pen, or a finger's press and
 * hold (`carry`; the board does the rest). Add stays the way to do it in one press (WCAG 2.5.7).
 */
const props = defineProps<{
    /** The cards the plan offers, keyed by id, in library order. */
    library: Partial<Record<CardId, CardDefinitionData>>;
    /** The draft board. */
    board: CardId[];
    /** The grid cells a board may fill. */
    cellLimit: number;
    /** The board shows beside the drawer, so a card can be dragged onto it. */
    carry: boolean;
}>();

const emit = defineEmits<{
    add: [id: CardId];
    remove: [id: CardId];
    close: [];
    /** A card picked up to drag onto the board. */
    carry: [id: CardId, event: PointerEvent];
}>();

const ICONS: Record<CardKind, Component> = {
    today: IconClock,
    kpi: IconDeviceAnalytics,
    chart: IconChartLine,
    table: IconTable,
};

const KIND_NAMES: Record<CardKind, string> = {
    today: 'Today',
    kpi: 'KPI Card',
    chart: 'Chart',
    table: 'Table',
};

const query = ref('');
const tab = ref<LibraryTab>('all');
const folded = ref<Set<GroupId>>(new Set());
const search = ref<HTMLInputElement | null>(null);

const cards = computed(() =>
    Object.values(props.library).filter(
        (card): card is CardDefinitionData => card !== undefined,
    ),
);

const groups = computed(() =>
    libraryGroups(cards.value, {
        query: query.value,
        tab: tab.value,
        title: (card) => __(card.title),
    }),
);

const onBoard = computed(() => new Set(props.board));
const left = computed(
    () => props.cellLimit - cellsUsed(props.board, props.library),
);

/** A search shows every match, folded group or not. */
function open(group: GroupId): boolean {
    return query.value.trim() !== '' || !folded.value.has(group);
}

function fold(group: GroupId): void {
    const next = new Set(folded.value);

    if (next.has(group)) {
        next.delete(group);
    } else {
        next.add(group);
    }

    folded.value = next;
}

function fits(card: CardDefinitionData): boolean {
    return cellsOf(card) <= left.value;
}

function press(card: CardDefinitionData): void {
    if (onBoard.value.has(card.id)) {
        emit('remove', card.id);
    } else if (fits(card)) {
        emit('add', card.id);
    }
}

/** Whether a card can be dragged out: the board beside, not on it yet, and it fits. */
function carriable(card: CardDefinitionData): boolean {
    return props.carry && !onBoard.value.has(card.id) && fits(card);
}

function onCardPointerDown(
    event: PointerEvent,
    card: CardDefinitionData,
): void {
    if (
        event.button !== 0 ||
        !carriable(card) ||
        (event.target as Element).closest('button, a, input, label')
    ) {
        return;
    }

    // A finger's press may yet be a scroll of the list; the board decides.
    if (event.pointerType !== 'touch') {
        event.preventDefault();
    }

    emit('carry', card.id, event);
}

function clear(): void {
    query.value = '';
    search.value?.focus();
}

// Escape closes the drawer and leaves edit mode on.
function onKeydown(event: KeyboardEvent): void {
    const inMenu =
        event.target instanceof Element &&
        event.target.closest('[role="menu"]') !== null;

    if (event.key === 'Escape' && !event.defaultPrevented && !inMenu) {
        event.preventDefault();
        emit('close');
    }
}

onMounted(() => {
    search.value?.focus({ preventScroll: true });
    window.addEventListener('keydown', onKeydown);
});

onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));
</script>

<template>
    <Teleport to="body">
        <aside
            class="add-cards"
            :aria-label="__('Add Cards')"
            data-page-export-exclude
            data-add-cards
        >
            <div class="add-cards__head">
                <h2 class="add-cards__title">{{ __('Customise') }}</h2>
                <button
                    type="button"
                    class="add-cards__close"
                    :aria-label="__('Close')"
                    data-add-cards-close
                    @click="emit('close')"
                >
                    <IconX :size="16" :stroke-width="2" />
                </button>
            </div>

            <div class="add-cards__tools">
                <label class="add-cards__search">
                    <IconSearch
                        :size="16"
                        :stroke-width="2"
                        aria-hidden="true"
                    />
                    <input
                        ref="search"
                        v-model="query"
                        type="search"
                        :placeholder="__('Search Cards')"
                        :aria-label="__('Search Cards')"
                    />
                    <button
                        v-if="query"
                        type="button"
                        class="add-cards__clear"
                        :aria-label="__('Clear search')"
                        @click="clear"
                    >
                        <IconX :size="14" :stroke-width="2.25" />
                    </button>
                </label>
                <div
                    class="add-cards__tabs"
                    role="group"
                    :aria-label="__('Card type')"
                >
                    <button
                        v-for="t in TABS"
                        :key="t.id"
                        type="button"
                        :class="{ on: tab === t.id }"
                        :aria-pressed="tab === t.id"
                        @click="tab = t.id"
                    >
                        {{ __(t.label) }}
                    </button>
                </div>
            </div>

            <div class="add-cards__list">
                <section
                    v-for="group in groups"
                    :key="group.id"
                    class="add-cards__group"
                    :data-library-group="group.id"
                >
                    <button
                        v-if="group.folds"
                        type="button"
                        class="add-cards__head-row add-cards__head-row--fold"
                        :aria-expanded="open(group.id)"
                        @click="fold(group.id)"
                    >
                        <IconChevronDown
                            :size="14"
                            :stroke-width="2"
                            class="add-cards__chevron"
                            aria-hidden="true"
                        />
                        {{ __(group.label) }}
                    </button>
                    <h3 v-else class="add-cards__head-row">
                        {{ __(group.label) }}
                    </h3>

                    <div v-show="open(group.id)" class="add-cards__sections">
                        <template
                            v-for="(section, index) in group.sections"
                            :key="index"
                        >
                            <h4 v-if="section.label" class="add-cards__page">
                                {{ __(section.label) }}
                            </h4>
                            <ul class="add-cards__cards">
                                <li
                                    v-for="card in section.cards"
                                    :key="card.id"
                                    class="add-cards__card"
                                    :class="{
                                        'add-cards__card--carry':
                                            carriable(card),
                                    }"
                                    :data-library-card="card.id"
                                    @pointerdown="
                                        onCardPointerDown($event, card)
                                    "
                                >
                                    <component
                                        :is="ICONS[card.kind]"
                                        :size="16"
                                        :stroke-width="1.75"
                                        class="add-cards__icon"
                                        role="img"
                                        :aria-label="__(KIND_NAMES[card.kind])"
                                    />
                                    <span class="add-cards__name">{{
                                        __(card.title)
                                    }}</span>
                                    <button
                                        type="button"
                                        class="add-cards__add"
                                        :class="{ on: onBoard.has(card.id) }"
                                        :disabled="
                                            !onBoard.has(card.id) && !fits(card)
                                        "
                                        :title="
                                            onBoard.has(card.id)
                                                ? __('Take it off the board')
                                                : fits(card)
                                                  ? undefined
                                                  : __(
                                                        'It takes :cells cells; :left are left.',
                                                        {
                                                            cells: String(
                                                                cellsOf(card),
                                                            ),
                                                            left: String(
                                                                Math.max(
                                                                    0,
                                                                    left,
                                                                ),
                                                            ),
                                                        },
                                                    )
                                        "
                                        :aria-label="
                                            onBoard.has(card.id)
                                                ? __(
                                                      ':card added. Press to take it off.',
                                                      {
                                                          card: __(card.title),
                                                      },
                                                  )
                                                : __('Add :card', {
                                                      card: __(card.title),
                                                  })
                                        "
                                        data-library-add
                                        @click="press(card)"
                                    >
                                        {{
                                            onBoard.has(card.id)
                                                ? __('Added')
                                                : __('Add')
                                        }}
                                    </button>
                                </li>
                            </ul>
                        </template>
                    </div>
                </section>

                <p v-if="!groups.length" class="add-cards__none">
                    {{ __('No cards match') }}
                </p>
            </div>
        </aside>
    </Teleport>
</template>

<style scoped>
.add-cards {
    position: fixed;
    top: var(--pane-inset, 8px);
    right: var(--pane-inset, 8px);
    bottom: var(--pane-inset, 8px);
    z-index: 90;
    display: flex;
    width: min(360px, calc(100vw - 2 * var(--pane-inset, 8px)));
    flex-direction: column;
    overflow: hidden;
    border-radius: 16px;
    background: var(--card);
    box-shadow:
        var(--el-modal),
        0 0 0 1px var(--card-line);
}

.add-cards__head {
    display: flex;
    flex: none;
    align-items: center;
    justify-content: space-between;
    gap: 4px;
    height: 48px;
    padding: 0 20px;
}

.add-cards__title {
    margin: 0;
    font-size: var(--fs-base);
    font-weight: var(--fw-semibold);
    line-height: 1.3;
    color: var(--ink);
}

.add-cards__close {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    margin-right: -6px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--ink2);
    cursor: pointer;
}

.add-cards__close:hover {
    background: var(--accent-soft);
    color: var(--ink);
}

.add-cards__tools {
    display: flex;
    flex: none;
    flex-direction: column;
    gap: 12px;
    padding: 0 20px 16px;
    border-bottom: 1px solid var(--line);
}

.add-cards__search {
    display: flex;
    align-items: center;
    gap: 7px;
    height: 36px;
    padding: 0 10px;
    border: 1px solid var(--line);
    border-radius: 8px;
    background: var(--card);
    color: var(--ink3);
    transition:
        border-color 150ms,
        box-shadow 150ms;
}

.add-cards__search:focus-within {
    border-color: var(--beely-blue);
    box-shadow: 0 0 0 3px rgb(6 0 236 / 12%);
}

.add-cards__search input {
    min-width: 0;
    flex: 1 1 auto;
    padding: 1px 2px;
    border: 0;
    outline: 0;
    background: transparent;
    font: inherit;
    font-size: var(--fs-sm);
    color: var(--ink);
}

.add-cards__search input::placeholder {
    color: var(--ink3);
}

.add-cards__search input::-webkit-search-cancel-button {
    display: none;
}

.add-cards__clear {
    display: inline-flex;
    padding: 2px;
    border: 0;
    border-radius: 4px;
    background: transparent;
    color: var(--beely-blue);
    cursor: pointer;
}

.add-cards__tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.add-cards__tabs button {
    height: 28px;
    padding: 0 12px;
    border: 1px solid var(--line);
    border-radius: 999px;
    background: var(--card);
    font: inherit;
    font-size: var(--fs-xs);
    font-weight: var(--fw-semibold);
    line-height: 1.5;
    color: var(--ink2);
    cursor: pointer;
}

.add-cards__tabs button:hover {
    border-color: color-mix(in srgb, var(--ink) 30%, transparent);
}

.add-cards__tabs button.on {
    border-color: var(--ink);
    background: var(--ink);
    color: #fff;
}

.add-cards__list {
    display: flex;
    min-height: 0;
    flex: 1 1 0;
    flex-direction: column;
    gap: 6px;
    overflow: auto;
    overscroll-behavior: contain;
    padding: 12px 20px 16px;
}

.add-cards__group {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.add-cards__head-row {
    display: flex;
    align-items: center;
    gap: 6px;
    margin: 0;
    padding: 10px 0 2px;
    border: 0;
    background: transparent;
    font: inherit;
    font-size: var(--fs-sm);
    font-weight: var(--fw-bold);
    line-height: 1.5;
    color: var(--ink);
    text-align: left;
}

.add-cards__head-row--fold {
    cursor: pointer;
}

.add-cards__chevron {
    flex: none;
    color: var(--ink3);
    transition: transform 150ms;
}

.add-cards__head-row--fold[aria-expanded='false'] .add-cards__chevron {
    transform: rotate(-90deg);
}

.add-cards__sections {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

/* A subheading over a run of a group's cards (the prototype's .bz-lib-page). */
.add-cards__page {
    margin: 6px 0 0;
    font-size: var(--fs-2xs);
    font-weight: var(--fw-bold);
    line-height: 1.5;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: var(--ink3);
}

.add-cards__cards {
    display: flex;
    flex-direction: column;
    gap: 6px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.add-cards__card {
    display: flex;
    min-height: 38px;
    align-items: center;
    gap: 10px;
    padding: 6px 8px 6px 10px;
    border: 1px solid var(--line2);
    border-radius: 8px;
    background: var(--card);
    user-select: none;
    -webkit-touch-callout: none;
}

/* A card that can be dragged onto the board, for any fine pointer there is (a touch laptop's mouse too). */
@media (any-pointer: fine) {
    .add-cards__card--carry {
        cursor: grab;
    }

    .add-cards__card--carry .add-cards__add {
        cursor: pointer;
    }
}

.add-cards__icon {
    flex: none;
    color: var(--ink3);
}

.add-cards__name {
    min-width: 0;
    flex: 1 1 auto;
    font-size: var(--fs-sm);
    font-weight: var(--fw-medium);
    line-height: 1.5;
    color: var(--ink);
}

.add-cards__add {
    flex: none;
    height: 26px;
    padding: 0 10px;
    border: 1px solid var(--line);
    border-radius: 6px;
    background: var(--card);
    font: inherit;
    font-size: var(--fs-xs);
    font-weight: var(--fw-semibold);
    line-height: 1.5;
    color: var(--ink);
    cursor: pointer;
}

.add-cards__add:hover:not(:disabled) {
    border-color: #9ca3af;
}

.add-cards__add.on {
    border-color: transparent;
    background: rgb(6 0 236 / 7%);
    color: var(--beely-blue);
}

.add-cards__add.on:hover {
    border-color: transparent;
    background: rgb(6 0 236 / 12%);
}

.add-cards__add:disabled {
    color: var(--ink3);
    cursor: not-allowed;
    opacity: 0.6;
}

.add-cards__add:focus-visible,
.add-cards__tabs button:focus-visible,
.add-cards__head-row--fold:focus-visible,
.add-cards__close:focus-visible {
    outline: 2px solid var(--beely-blue);
    outline-offset: 1px;
}

.add-cards__none {
    margin: 12px 0;
    font-size: var(--fs-sm);
    color: var(--ink3);
    text-align: center;
}
</style>
