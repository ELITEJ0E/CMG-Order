import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import type { ComputedRef, Ref, ShallowRef } from 'vue';
import { setHeightTileBody } from '@/components/page/tile-size';

/** The room Show All takes when it is not drawn yet: its 40px row. */
const SHOW_ALL_ROOM = 40;

/**
 * A card's items in a card grid tile of a set height (F7, HITL 42): the items
 * that fit between the list's top and the foot of the tile's body show, then
 * Show All, which marks the list `data-shown-all` so the tile grows to every
 * item. A tile never cuts an item off or scrolls inside. On a page, or in a
 * tile of its own height, every item shows.
 *
 * Items past the fit carry `data-fit-more` (`isMore`), which hides them. Each
 * fit draws them for a moment (`data-measuring`, in one layout with no paint
 * between), so items of any height count where they truly fall: small cards
 * in rows, funnel stages under lines that wrap.
 */
export function useTileFit(options: {
    /** The items' parent; Show Fewer scrolls back to it. */
    list: Readonly<ShallowRef<HTMLElement | null>>;
    /** The Show All button, whose room the items leave when not all fit. */
    button: Readonly<ShallowRef<HTMLElement | null>>;
    /** The items as drawn, among the list's children. */
    items: string;
    /** How many items there are. */
    count: () => number;
}): {
    open: Ref<boolean>;
    collapsible: ComputedRef<boolean>;
    isMore: (index: number) => boolean;
    toggleOpen: () => void;
} {
    const open = ref(false);
    /** The items that fit in the tile's body; null outside such a tile. */
    const fitted = ref<number | null>(null);
    const collapsible = computed(
        () => fitted.value !== null && options.count() > fitted.value,
    );

    function isMore(index: number): boolean {
        return !open.value && collapsible.value && index >= fitted.value!;
    }

    function fit() {
        const list = options.list.value;
        const body = setHeightTileBody(list);

        if (!list || !body || open.value) {
            return;
        }

        list.dataset.measuring = '';

        const bottoms = Array.from(
            list.querySelectorAll(`:scope > ${options.items}`),
            (item) => item.getBoundingClientRect().bottom,
        );

        delete list.dataset.measuring;

        const edge = body.getBoundingClientRect().bottom;
        const foot = edge - parseFloat(getComputedStyle(body).paddingBottom);
        const within = (limit: number) => {
            const past = bottoms.findIndex((bottom) => bottom > limit + 0.5);

            return past === -1 ? bottoms.length : past;
        };

        if (within(foot) >= bottoms.length) {
            fitted.value = options.count();

            return;
        }

        const button =
            options.button.value?.getBoundingClientRect().height ||
            SHOW_ALL_ROOM;

        // Show All may sit in the card's foot padding: a row with room of its own.
        fitted.value = Math.max(1, within(Math.min(foot, edge - button)));
    }

    let resizes: ResizeObserver | null = null;

    function observe() {
        const body = setHeightTileBody(options.list.value);

        resizes?.disconnect();

        if (!body || typeof ResizeObserver === 'undefined') {
            fitted.value = null;

            return;
        }

        resizes = new ResizeObserver(fit);
        resizes.observe(body);
    }

    onMounted(observe);
    watch(options.count, () => nextTick(observe));
    onBeforeUnmount(() => resizes?.disconnect());

    /** Show Fewer from far down: back to the list's top, under the filter bar. */
    function toggleOpen() {
        open.value = !open.value;

        if (!open.value) {
            nextTick(() => {
                const list = options.list.value;

                if (list && list.getBoundingClientRect().top < 0) {
                    list.scrollIntoView({ block: 'start' });
                }
            });
        }
    }

    return { open, collapsible, isMore, toggleOpen };
}
