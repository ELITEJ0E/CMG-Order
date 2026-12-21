<script setup lang="ts">
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    shallowRef,
    watch,
} from 'vue';
import { tileSize } from '@/data/card-components';
import { __ } from '@/i18n';
import type { CardDefinitionData, CardId } from '@/types/generated/Cards';
import { COLUMNS, KIND_LABELS, pack, rowsOf, spanOf } from './board';
import EditBlock from './EditBlock.vue';
import { cellsUsed } from './library';

/**
 * Customise's board (the prototype's `.bz-ed`, HITL 47 a): My Dashboard as
 * blocks, each at its card's place and size scaled down so the whole layout
 * fits on screen, on a white page with the grid's columns drawn faintly
 * behind while a card moves.
 *
 * - Drag a block to move its card: it lifts, a dashed slot shows where it
 *   will land and the others slide aside; near an edge the page scrolls.
 *   Escape puts it back. On touch, drag by the block's handle.
 * - ⋯ on a block: Move to Top, Up, Down, to Bottom, Remove. × removes it.
 * - Keyboard: Space picks up the focused block, the arrow keys move it,
 *   Space or Enter drops it, Escape puts it back; Enter opens ⋯, Delete
 *   removes it.
 * - A card carried in from Add Cards (`carryIn`, while the board shows
 *   beside the drawer; a finger presses and holds): a copy follows the
 *   pointer; over the board the card is added and moves as any block; let
 *   go off the board, or Escape, and it isn't.
 *
 * Places come from the order alone (`pack()`, as the grid's `row dense`
 * flow), measured against the live grid it stands in for (`grid`).
 *
 * Under the blocks, the end of the board with the cells the limit leaves
 * ("32 of 48 cells left").
 */
const props = defineProps<{
    /** The draft board, in order. */
    cards: CardId[];
    library: Partial<Record<CardId, CardDefinitionData>>;
    /** The live card grid, hidden while editing: its width, row and gap. */
    grid: HTMLElement | null;
    /** The grid cells a board may fill. */
    cellLimit: number;
}>();

const emit = defineEmits<{
    move: [id: CardId, index: number];
    remove: [id: CardId];
    /** A card carried in from Add Cards, at the end; it then moves into place. */
    add: [id: CardId];
}>();

const editor = ref<HTMLElement | null>(null);
const map = ref<HTMLElement | null>(null);
/** The white page the blocks sit on: a carried card is over the board when over it. */
const sheet = ref<HTMLElement | null>(null);

const reduceMotion =
    typeof window !== 'undefined' &&
    window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
const SLIDE = reduceMotion ? 0 : 180;

/** The cards the board draws: on the board and in the library. */
const blocks = computed(() =>
    props.cards.flatMap((id) => {
        const card = props.library[id];

        return card ? [card] : [];
    }),
);

// ---- measuring the live grid and fitting the board on screen

const metrics = shallowRef({ width: 0, row: 236, gap: 16 });
const room = shallowRef({ width: 0, height: 0, phone: false });

function measure(): void {
    const grid = props.grid;

    if (grid) {
        const style = getComputedStyle(grid);
        metrics.value = {
            width: grid.clientWidth,
            row: parseFloat(style.getPropertyValue('--dg-row')) || 236,
            gap: parseFloat(style.columnGap) || 16,
        };
    }

    const el = editor.value;

    if (el) {
        const scroller = scrollerOf(el);
        const top =
            el.getBoundingClientRect().top -
            (scroller === document.scrollingElement
                ? 0
                : scroller.getBoundingClientRect().top);
        const viewport =
            scroller === document.scrollingElement
                ? window.innerHeight
                : scroller.clientHeight;

        room.value = {
            width: el.clientWidth,
            height: viewport - Math.max(0, top),
            phone: window.innerWidth <= 767,
        };
    }
}

const placements = computed(() =>
    pack(
        blocks.value.map((card) => spanOf(tileSize(card), metrics.value.width)),
    ),
);

/** The board's padding, as the prototype's (12px on a phone). */
const pad = computed(() => (room.value.phone ? 12 : 20));

/**
 * The scale, as the prototype fits it: 80% of what fits the whole layout on
 * screen (never above life size, never below 14%, or 60% on a phone, which
 * scrolls instead), but never so small that the narrowest block is under
 * 112px wide.
 */
const scale = computed(() => {
    const { width, row, gap } = metrics.value;

    if (width <= 0 || room.value.width <= 0) {
        return 0.5;
    }

    const rows = rowsOf(placements.value);
    const height = rows ? rows * row + (rows - 1) * gap : row;
    const frame = pad.value * 2 + 2;
    const fitWidth = (room.value.width - frame) / width;
    const fitHeight = (room.value.height - 60 - frame) / height;
    const floor = room.value.phone ? 0.6 : 0.14;
    let s = Math.min(fitWidth, 1, Math.max(fitHeight, floor)) * 0.8;

    const narrowest = Math.min(
        ...placements.value.map((p) => columnsWidth(p.cols)),
    );

    if (Number.isFinite(narrowest) && narrowest > 0) {
        s = Math.max(s, Math.min(fitWidth, 112 / narrowest));
    }

    return s;
});

const column = computed(
    () => (metrics.value.width - (COLUMNS - 1) * metrics.value.gap) / COLUMNS,
);

function columnsWidth(cols: number): number {
    return cols * column.value + (cols - 1) * metrics.value.gap;
}

function rowsHeight(rows: number): number {
    return rows * metrics.value.row + (rows - 1) * metrics.value.gap;
}

const boxes = computed(() =>
    placements.value.map((p) => {
        const s = scale.value;
        const width = columnsWidth(p.cols) * s;
        const height = rowsHeight(p.rows) * s;

        return {
            left: p.col * (column.value + metrics.value.gap) * s,
            top: p.row * (metrics.value.row + metrics.value.gap) * s,
            width,
            height,
            narrow: width < 150,
            tall: height >= 90,
            mini: height < 40,
        };
    }),
);

const mapSize = computed(() => {
    const rows = rowsOf(placements.value);

    return {
        width: Math.round(metrics.value.width * scale.value),
        // An empty board still shows a page, a row high.
        height: Math.round(
            (rows ? rowsHeight(rows) : metrics.value.row) * scale.value,
        ),
    };
});

/** The cells the limit leaves. */
const left = computed(() =>
    Math.max(0, props.cellLimit - cellsUsed(props.cards, props.library)),
);

const guides = computed(() =>
    Array.from({ length: COLUMNS }, (_, i) => ({
        left: i * (column.value + metrics.value.gap) * scale.value,
        width: column.value * scale.value,
    })),
);

/** Where a card is drawn, by id. */
const boxOf = computed(() => {
    const out: Partial<Record<CardId, (typeof boxes.value)[number]>> = {};

    blocks.value.forEach((card, i) => {
        out[card.id] = boxes.value[i];
    });

    return out;
});

/**
 * The blocks in the order they came onto the board, not the board's order:
 * a block that moves keeps its place in the page, so it slides rather than
 * jumps and keeps focus. Each says its position.
 */
const rendered = ref<CardId[]>([]);

watch(
    blocks,
    (now) => {
        const ids = now.map((card) => card.id);
        rendered.value = [
            ...rendered.value.filter((id) => ids.includes(id)),
            ...ids.filter((id) => !rendered.value.includes(id)),
        ];
    },
    { immediate: true },
);

function indexOf(id: CardId): number {
    return blocks.value.findIndex((card) => card.id === id);
}

function label(card: CardDefinitionData): string {
    return __(
        ':card, :kind, position :position of :count. Space to move, Enter for options.',
        {
            card: __(card.title),
            kind: __(KIND_LABELS[card.kind]),
            position: String(indexOf(card.id) + 1),
            count: String(blocks.value.length),
        },
    );
}

// ---- announcing, focusing, showing

const announcement = ref('');

function say(text: string): void {
    announcement.value = '';
    window.setTimeout(() => (announcement.value = text), 30);
}

function where(id: CardId): string {
    const card = props.library[id];

    return __(':card, position :position of :count', {
        card: card ? __(card.title) : id,
        position: String(indexOf(id) + 1),
        count: String(blocks.value.length),
    });
}

function blockEl(id: CardId): HTMLElement | null {
    return (
        map.value?.querySelector<HTMLElement>(`[data-card-id="${id}"]`) ?? null
    );
}

function focusBlock(id: CardId): void {
    blockEl(id)?.focus({ preventScroll: true });
}

function scrollerOf(el: HTMLElement): HTMLElement {
    let node = el.parentElement;

    while (node && node !== document.body) {
        if (/(auto|scroll)/.test(getComputedStyle(node).overflowY)) {
            return node;
        }

        node = node.parentElement;
    }

    return document.scrollingElement as HTMLElement;
}

function viewportOf(scroller: HTMLElement): { top: number; bottom: number } {
    return scroller === document.scrollingElement
        ? { top: 0, bottom: window.innerHeight }
        : scroller.getBoundingClientRect();
}

/**
 * Scrolls a block into view, as `nearest` does, but clear of what is pinned
 * over the page's top: the filter bar and the edit bar under it.
 */
function reveal(id: CardId): void {
    const el = blockEl(id);

    if (!el) {
        return;
    }

    const scroller = scrollerOf(el);
    const view = viewportOf(scroller);
    const bar = document
        .querySelector('[data-customise-bar]')
        ?.getBoundingClientRect();
    const top = Math.max(view.top, bar?.bottom ?? view.top) + 12;
    const bottom = view.bottom - 24;
    const rect = el.getBoundingClientRect();
    let by = 0;

    if (rect.top < top) {
        by = rect.top - top;
    } else if (rect.bottom > bottom) {
        by = Math.min(rect.bottom - bottom, rect.top - top);
    }

    if (by) {
        scroller.scrollBy({
            top: by,
            behavior: reduceMotion ? 'auto' : 'smooth',
        });
    }
}

const flashed = ref<CardId | null>(null);
let flashTimer = 0;

/** Outlines a block for a moment: one just moved, or just added (1.6s). */
function flash(id: CardId, ms = 1400): void {
    window.clearTimeout(flashTimer);
    flashed.value = id;
    flashTimer = window.setTimeout(() => (flashed.value = null), ms);
}

// ---- moving and removing

function moveCard(id: CardId, index: number): void {
    emit('move', id, index);
}

function moveFromMenu(id: CardId, index: number): void {
    moveCard(id, index);
    void nextTick(() => {
        say(__('Moved. :where.', { where: where(id) }));
        focusBlock(id);
        window.setTimeout(() => {
            reveal(id);
            flash(id);
        }, SLIDE);
    });
}

function remove(id: CardId): void {
    const index = indexOf(id);
    const card = props.library[id];
    emit('remove', id);
    say(__(':card removed.', { card: card ? __(card.title) : id }));
    void nextTick(() => {
        const next = blocks.value[Math.min(index, blocks.value.length - 1)];

        if (next) {
            focusBlock(next.id);
        }
    });
}

/** The block whose ⋯ menu is open. */
const menuFor = ref<CardId | null>(null);

function setMenu(id: CardId, open: boolean): void {
    if (open) {
        menuFor.value = id;
    } else if (menuFor.value === id) {
        menuFor.value = null;
    }
}

// ---- dragging

interface Drag {
    id: CardId;
    /** Where it was picked up, for Escape. */
    home: number;
    /** The pointer's offset in the block. */
    dx: number;
    dy: number;
    x: number;
    y: number;
    /** The block the pointer last moved it over, so it moves once per block. */
    lastTarget: CardId | 'end' | null;
    /** The index it came from on the last move, to stop it swinging back. */
    previous: number;
    lastX: number;
    lastY: number;
    /** No move before this time, while the others slide. */
    lock: number;
    /** Carried in from Add Cards: put back means not added. */
    fromLibrary: boolean;
}

const drag = shallowRef<Drag | null>(null);
/** The lifted copy: where it is and its size. */
const lift = shallowRef<{
    id: CardId;
    x: number;
    y: number;
    width: number;
    /** Null for the copy carried from Add Cards: its name and kind, no sketch. */
    height: number | null;
    scale: number;
    up: boolean;
    /** The copy carried from Add Cards, before it reaches the board. */
    ghost?: boolean;
} | null>(null);
/** A card carried from Add Cards, not on the board yet. */
const carrying = shallowRef<CardId | null>(null);
const sorting = computed(() => drag.value !== null || carrying.value !== null);

function placeLift(x: number, y: number, scale: number): void {
    if (lift.value) {
        lift.value = { ...lift.value, x, y, scale };
    }
}

function begin(id: CardId, startX: number, startY: number): void {
    const el = blockEl(id);

    if (!el) {
        return;
    }

    const rect = el.getBoundingClientRect();
    menuFor.value = null;
    drag.value = {
        id,
        home: indexOf(id),
        dx: startX - rect.left,
        dy: startY - rect.top,
        x: startX,
        y: startY,
        lastTarget: null,
        previous: -1,
        lastX: startX,
        lastY: startY,
        lock: 0,
        fromLibrary: false,
    };
    lift.value = {
        id,
        x: rect.left,
        y: rect.top,
        width: rect.width,
        height: rect.height,
        scale: 1,
        up: false,
    };
    requestAnimationFrame(() => {
        if (lift.value) {
            lift.value = { ...lift.value, up: true };
        }
    });
    say(
        __('Picked up :where.', {
            where: where(id),
        }),
    );
    requestAnimationFrame(autoScroll);
}

/** What the pointer is over: a block, the board's end, or nothing. */
function hit(x: number, y: number): CardId | 'end' | null {
    const el = document.elementFromPoint(x, y);
    const block = el?.closest<HTMLElement>('[data-card-id]');

    if (block && map.value?.contains(block)) {
        return block.dataset.cardId as CardId;
    }

    if (el && editor.value?.contains(el)) {
        const last = blocks.value[blocks.value.length - 1];
        const lastEl = last && blockEl(last.id);

        if (lastEl && y > lastEl.getBoundingClientRect().bottom) {
            return 'end';
        }
    }

    return null;
}

function over(x: number, y: number): void {
    const d = drag.value;

    if (!d) {
        return;
    }

    const target = hit(x, y);
    const now = performance.now();

    if (!target) {
        d.lastTarget = null;

        return;
    }

    if (target === d.id || target === d.lastTarget || now < d.lock) {
        return;
    }

    const from = indexOf(d.id);
    const to = target === 'end' ? blocks.value.length - 1 : indexOf(target);

    if (to < 0 || to === from) {
        return;
    }

    // No back-and-forth under a pointer that hasn't moved.
    if (
        to === d.previous &&
        Math.abs(x - d.lastX) + Math.abs(y - d.lastY) < 8
    ) {
        return;
    }

    moveCard(d.id, to);
    d.previous = from;
    d.lastTarget = target;
    d.lastX = x;
    d.lastY = y;
    d.lock = now + SLIDE + 20;
}

/** Scrolls the page while the pointer is near its top or bottom. */
function autoScroll(): void {
    const d = drag.value;

    if (!d || !editor.value) {
        return;
    }

    const scroller = scrollerOf(editor.value);
    const view = viewportOf(scroller);
    const zone = 72;
    let step = 0;

    if (d.y < view.top + zone) {
        step = -Math.ceil(((view.top + zone - d.y) / zone) * 16);
    } else if (d.y > view.bottom - zone) {
        step = Math.ceil(((d.y - (view.bottom - zone)) / zone) * 16);
    }

    if (step) {
        const before = scroller.scrollTop;
        scroller.scrollTop += step;

        if (scroller.scrollTop !== before) {
            d.lastTarget = null;
        }
    }

    // Each frame, not only on a pointer move: a pointer that came to rest
    // over a block while the others slid still moves the card there.
    over(d.x, d.y);

    requestAnimationFrame(autoScroll);
}

function end(cancel: boolean): void {
    const d = drag.value;

    if (!d) {
        return;
    }

    drag.value = null;

    if (cancel && d.fromLibrary) {
        lift.value = null;
        emit('remove', d.id);
        say(__(':card not added.', { card: titleOf(d.id) }));

        return;
    }

    if (cancel) {
        moveCard(d.id, d.home);
    }

    // The lifted copy settles onto the block's place, then goes.
    void nextTick(() => {
        say(
            cancel
                ? __('Move cancelled. :where.', { where: where(d.id) })
                : __('Dropped. :where.', { where: where(d.id) }),
        );

        const rect = blockEl(d.id)?.getBoundingClientRect();

        if (rect && lift.value) {
            lift.value = {
                ...lift.value,
                x: rect.left,
                y: rect.top,
                scale: 1,
                up: false,
            };
        }

        window.setTimeout(() => (lift.value = null), SLIDE ? 170 : 0);
    });
}

function onPointerDown(event: PointerEvent, id: CardId): void {
    const target = event.target as HTMLElement;

    if (
        event.button !== 0 ||
        drag.value ||
        target.closest('[data-block-more], [data-block-remove]')
    ) {
        return;
    }

    // On touch the block scrolls the page; its handle moves it.
    if (event.pointerType === 'touch' && !target.closest('[data-block-grip]')) {
        return;
    }

    event.preventDefault();
    focusBlock(id);

    const startX = event.clientX;
    const startY = event.clientY;
    const pointer = event.pointerId;
    let started = false;

    const move = (e: PointerEvent) => {
        if (e.pointerId !== pointer) {
            return;
        }

        if (
            !started &&
            Math.abs(e.clientX - startX) + Math.abs(e.clientY - startY) > 5
        ) {
            started = true;
            begin(id, startX, startY);
        }

        const d = drag.value;

        if (started && d) {
            e.preventDefault();
            d.x = e.clientX;
            d.y = e.clientY;
            placeLift(d.x - d.dx, d.y - d.dy, 1.03);
            over(d.x, d.y);
        }
    };

    const up = (e: PointerEvent) => {
        if (e.pointerId !== pointer) {
            return;
        }

        window.removeEventListener('pointermove', move, true);
        window.removeEventListener('pointerup', up, true);
        window.removeEventListener('pointercancel', up, true);

        if (started) {
            end(e.type === 'pointercancel');
        }
    };

    window.addEventListener('pointermove', move, true);
    window.addEventListener('pointerup', up, true);
    window.addEventListener('pointercancel', up, true);
}

// ---- carrying a card in from Add Cards

function titleOf(id: CardId): string {
    const card = props.library[id];

    return card ? __(card.title) : id;
}

function onBoard(x: number, y: number): boolean {
    const el = document.elementFromPoint(x, y);

    return !!el && !!sheet.value?.contains(el);
}

/** A finger picks a card up by holding still this long (dnd-kit's touch default)… */
const HOLD_MS = 250;
/** …moving no more than this; more is a scroll of the list. */
const HOLD_TOLERANCE = 5;

/**
 * Carries a card from Add Cards onto the board (the prototype's 6 Nov
 * drag): a copy of its block follows the pointer; once the pointer is over
 * the board the card is added at the end and becomes the moving block, so
 * the others make room and the dashed slot shows where it lands. Let go off
 * the board, or Escape, and it isn't added. Add still adds it to the end in
 * one press (WCAG 2.5.7).
 *
 * A mouse or pen picks it up past 5px. A finger picks it up by press and
 * hold, so a swipe still scrolls the list: held still for 250ms it lifts,
 * and the page stops scrolling under it until it is let go.
 */
function carryIn(id: CardId, event: PointerEvent): void {
    if (drag.value || carrying.value) {
        return;
    }

    const touch = event.pointerType === 'touch';
    const startX = event.clientX;
    const startY = event.clientY;
    const pointer = event.pointerId;
    let lastX = startX;
    let lastY = startY;
    let started = false;
    /** Added, waiting for its block to render. */
    let adding = false;
    let holdTimer = 0;

    const stop = () => {
        window.clearTimeout(holdTimer);
        window.removeEventListener('pointermove', move, true);
        window.removeEventListener('pointerup', up, true);
        window.removeEventListener('pointercancel', up, true);
        window.removeEventListener('keydown', escape, true);
        window.removeEventListener('touchmove', holdScroll, true);
        window.removeEventListener('contextmenu', noMenu, true);
    };

    /** Once a finger has picked the card up, the page doesn't scroll under it. */
    const holdScroll = (e: TouchEvent) => {
        if (started) {
            e.preventDefault();
        }
    };

    /** A long press opens no context menu while it carries. */
    const noMenu = (e: Event) => e.preventDefault();

    const pickUp = (x: number, y: number) => {
        started = true;
        menuFor.value = null;
        carrying.value = id;
        lift.value = {
            id,
            x: x - 24,
            y: y - 18,
            width: 184,
            height: null,
            scale: 1,
            up: false,
            ghost: true,
        };
        requestAnimationFrame(() => {
            if (lift.value?.ghost) {
                lift.value = { ...lift.value, up: true };
            }
        });
        say(
            __('Picked up :card. Drop it on the layout to add it.', {
                card: titleOf(id),
            }),
        );
    };

    const dropGhost = () => {
        carrying.value = null;
        lift.value = null;
        say(__(':card not added.', { card: titleOf(id) }));
    };

    const move = (e: PointerEvent) => {
        if (e.pointerId !== pointer) {
            return;
        }

        const x = e.clientX;
        const y = e.clientY;
        lastX = x;
        lastY = y;
        const moved = Math.abs(x - startX) + Math.abs(y - startY);

        if (!started) {
            if (touch) {
                // Moving before the hold is up is a scroll: let it be one.
                if (moved > HOLD_TOLERANCE) {
                    stop();
                }

                return;
            }

            if (moved <= 5) {
                return;
            }

            pickUp(x, y);
        }

        e.preventDefault();

        if (carrying.value) {
            placeLift(x - 24, y - 18, 1);

            if (adding || !onBoard(x, y)) {
                return;
            }

            adding = true;
            emit('add', id);
            void nextTick(() => {
                const el = blockEl(id);

                if (!el || carrying.value !== id) {
                    return;
                }

                carrying.value = null;
                lift.value = null;
                begin(id, x, y);

                const d = drag.value;

                if (d) {
                    const rect = el.getBoundingClientRect();
                    d.fromLibrary = true;
                    d.dx = Math.min(24, rect.width / 2);
                    d.dy = Math.min(18, rect.height / 2);
                    d.x = x;
                    d.y = y;
                    placeLift(x - d.dx, y - d.dy, 1.03);
                }
            });

            return;
        }

        const d = drag.value;

        if (d) {
            d.x = x;
            d.y = y;
            placeLift(x - d.dx, y - d.dy, 1.03);
            over(x, y);
        }
    };

    const up = (e: PointerEvent) => {
        if (e.pointerId !== pointer) {
            return;
        }

        stop();

        if (!started) {
            return;
        }

        if (carrying.value === id) {
            dropGhost();

            if (adding) {
                emit('remove', id);
            }

            return;
        }

        if (drag.value?.id === id) {
            const off =
                e.type === 'pointercancel' || !onBoard(e.clientX, e.clientY);
            end(off);

            if (!off) {
                focusBlock(id);
                window.setTimeout(() => flash(id), SLIDE + 20);
            }
        }
    };

    // Escape before the card reaches the board; on it, the drag's own Escape.
    const escape = (e: KeyboardEvent) => {
        if (e.key !== 'Escape' || carrying.value !== id) {
            return;
        }

        e.preventDefault();
        e.stopPropagation();
        stop();
        dropGhost();

        if (adding) {
            emit('remove', id);
        }
    };

    window.addEventListener('pointermove', move, true);
    window.addEventListener('pointerup', up, true);
    window.addEventListener('pointercancel', up, true);
    window.addEventListener('keydown', escape, true);

    if (touch) {
        // Not passive, or it couldn't stop the scroll.
        window.addEventListener('touchmove', holdScroll, {
            capture: true,
            passive: false,
        });
        window.addEventListener('contextmenu', noMenu, true);
        holdTimer = window.setTimeout(() => pickUp(lastX, lastY), HOLD_MS);
    }
}

// ---- the keyboard

/** The block picked up with Space, and where it was. */
const picked = shallowRef<{ id: CardId; home: number } | null>(null);

function drop(cancel: boolean): void {
    const p = picked.value;

    if (!p) {
        return;
    }

    picked.value = null;

    if (cancel) {
        moveCard(p.id, p.home);
    }

    void nextTick(() => {
        focusBlock(p.id);
        say(
            cancel
                ? __('Move cancelled. :where.', { where: where(p.id) })
                : __('Dropped. :where.', { where: where(p.id) }),
        );
    });
}

function onBlockKeydown(event: KeyboardEvent, id: CardId): void {
    // Keys on the block itself, not its buttons.
    if (event.target !== event.currentTarget) {
        return;
    }

    const p = picked.value;

    if (p) {
        const from = indexOf(p.id);
        let to: number | null = null;

        switch (event.key) {
            case 'ArrowLeft':
            case 'ArrowUp':
                to = from - 1;
                break;
            case 'ArrowRight':
            case 'ArrowDown':
                to = from + 1;
                break;
            case 'Home':
                to = 0;
                break;
            case 'End':
                to = blocks.value.length - 1;
                break;
            case ' ':
            case 'Enter':
                event.preventDefault();
                drop(false);

                return;
            case 'Escape':
                event.preventDefault();
                event.stopPropagation();
                drop(true);

                return;
            case 'Tab':
                drop(false);

                return;
        }

        if (to !== null) {
            event.preventDefault();
            to = Math.max(0, Math.min(to, blocks.value.length - 1));

            if (to !== from) {
                moveCard(p.id, to);
                void nextTick(() => {
                    focusBlock(p.id);
                    reveal(p.id);
                    say(`${where(p.id)}.`);
                });
            }
        }

        return;
    }

    if (event.key === ' ') {
        event.preventDefault();
        picked.value = { id, home: indexOf(id) };
        say(
            __(
                'Picked up :where. Use the arrow keys to move it, Space to drop it, Escape to cancel.',
                { where: where(id) },
            ),
        );
    } else if (event.key === 'Enter') {
        event.preventDefault();
        menuFor.value = id;
    } else if (event.key === 'Delete' || event.key === 'Backspace') {
        event.preventDefault();
        remove(id);
    }
}

/** Escape while dragging puts the card back. */
function onWindowKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && drag.value) {
        event.preventDefault();
        event.stopPropagation();
        end(true);
    }
}

// ---- keeping the board fitted

let observer: ResizeObserver | null = null;

onMounted(() => {
    measure();
    observer = new ResizeObserver(() => measure());

    if (editor.value) {
        observer.observe(editor.value);
    }

    if (props.grid) {
        observer.observe(props.grid);
    }

    window.addEventListener('resize', measure);
    window.addEventListener('keydown', onWindowKeydown, true);
});

onBeforeUnmount(() => {
    observer?.disconnect();
    window.removeEventListener('resize', measure);
    window.removeEventListener('keydown', onWindowKeydown, true);
    window.clearTimeout(flashTimer);
    drag.value = null;
});

defineExpose({ flash, reveal, carryIn });
</script>

<template>
    <div
        ref="editor"
        class="edit-board"
        role="region"
        :aria-label="__('Dashboard layout')"
        data-customise-board
    >
        <div
            ref="sheet"
            class="edit-board__page"
            :style="{ '--pad': `${pad}px` }"
        >
            <div
                ref="map"
                class="edit-board__map"
                :class="{ 'edit-board__map--sorting': sorting || picked }"
                role="list"
                :style="{
                    width: `${mapSize.width}px`,
                    height: `${mapSize.height}px`,
                }"
            >
                <div class="edit-board__guides" aria-hidden="true">
                    <i
                        v-for="(guide, i) in guides"
                        :key="i"
                        :style="{
                            left: `${guide.left}px`,
                            width: `${guide.width}px`,
                        }"
                    />
                </div>
                <template v-for="id in rendered" :key="id">
                    <EditBlock
                        v-if="library[id] && boxOf[id]"
                        :card="library[id]"
                        :index="indexOf(id)"
                        :count="blocks.length"
                        :narrow="boxOf[id].narrow"
                        :tall="boxOf[id].tall"
                        :mini="boxOf[id].mini"
                        :placeholder="drag?.id === id"
                        :marked="picked?.id === id || flashed === id"
                        :menu-open="menuFor === id"
                        :style="{
                            left: `${boxOf[id].left}px`,
                            top: `${boxOf[id].top}px`,
                            width: `${boxOf[id].width}px`,
                            height: `${boxOf[id].height}px`,
                        }"
                        role="listitem"
                        tabindex="0"
                        :aria-label="label(library[id])"
                        @update:menu-open="setMenu(id, $event)"
                        @move="moveFromMenu(id, $event)"
                        @remove="remove(id)"
                        @pointerdown="onPointerDown($event, id)"
                        @keydown="onBlockKeydown($event, id)"
                    />
                </template>
            </div>
            <p class="edit-board__end" data-board-end>
                <span>{{ __('End of board') }}</span>
                <span data-board-room>{{
                    __(':left of :limit cells left', {
                        left: String(left),
                        limit: String(cellLimit),
                    })
                }}</span>
            </p>
        </div>

        <EditBlock
            v-if="lift && library[lift.id]"
            :card="library[lift.id]!"
            :index="0"
            :count="1"
            :narrow="lift.width < 150"
            :tall="lift.height === null || lift.height >= 90"
            :mini="lift.height === null || lift.height < 40"
            lifted
            aria-hidden="true"
            :class="{
                'edit-block--up': lift.up,
                'edit-block--ghost': lift.ghost,
            }"
            :style="{
                width: `${lift.width}px`,
                height: lift.height === null ? undefined : `${lift.height}px`,
                transform: `translate(${lift.x}px, ${lift.y}px) scale(${lift.scale})`,
            }"
        />

        <div class="sr-only" aria-live="polite">{{ announcement }}</div>
    </div>
</template>

<style scoped>
.edit-board {
    position: relative;
    padding: 4px 0 24px;
}

.edit-board__page {
    position: relative;
    box-sizing: border-box;
    width: fit-content;
    max-width: 100%;
    margin: 4px auto 0;
    overflow: hidden;
    padding: var(--pad);
    border: 1px solid var(--card-line);
    border-radius: 16px;
    background: var(--card);
    box-shadow: var(--el-card);
}

.edit-board__map {
    position: relative;
    margin: 0;
    touch-action: pan-y;
}

.edit-board__guides {
    position: absolute;
    inset: 0;
    z-index: 0;
    opacity: 0;
    pointer-events: none;
    transition: opacity 200ms ease;
}

.edit-board__guides i {
    position: absolute;
    top: calc(-1 * var(--pad));
    bottom: calc(-1 * var(--pad));
    background: color-mix(in srgb, var(--beely-blue) 3%, var(--accent-soft));
}

/* The end of the board: a rule the map's width, the cells left beside its name. */
.edit-board__end {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 4px 12px;
    margin: 12px 0 0;
    padding-top: 8px;
    border-top: 2px solid var(--ink4);
    font-size: var(--fs-xs);
    font-weight: var(--fw-medium);
    color: var(--ink3);
}

.edit-board__map--sorting .edit-board__guides {
    opacity: 1;
}

/* The copy carried from Add Cards follows the pointer at once (the prototype's `.bz-lib-ghost`). */
.edit-block--ghost {
    border-color: var(--beely-blue);
    background: var(--card);
    transition: box-shadow 160ms;
}

@media (prefers-reduced-motion: reduce) {
    .edit-board__guides {
        transition: none;
    }
}
</style>
