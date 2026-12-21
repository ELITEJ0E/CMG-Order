import { onBeforeUnmount, ref } from 'vue';
import type { Ref } from 'vue';
import { chosenOrAll, toApplied } from '@/lib/filter-pill';
import { selectionsEqual } from '@/lib/multi-select-filter-draft';
import type { DashboardFilterOption } from '@/types/dashboard';

/**
 * A dimension popover's ticks (hi-fi v0.1 spec, Filters): each tick applies
 * at once, with no Done. Ticks in quick succession apply together, after a
 * short pause, so a run of clicks is one page visit. Clear empties the
 * ticks so a few can be picked; nothing applies until one is, and closing
 * with none leaves the filter as it was.
 */
export function useLiveSelection(
    options: Ref<readonly DashboardFilterOption[]>,
    applied: Ref<readonly string[]>,
    commit: (ids: string[]) => void,
    pauseMs = 400,
) {
    const draft = ref<string[]>([]);
    let timer: ReturnType<typeof setTimeout> | undefined;

    function hydrate() {
        draft.value = chosenOrAll(applied.value, options.value);
    }

    function flush() {
        clearTimeout(timer);
        timer = undefined;

        if (draft.value.length === 0) {
            return;
        }

        const next = toApplied(draft.value, options.value);

        if (!selectionsEqual(next, [...applied.value])) {
            commit(next);
        }
    }

    function set(ids: string[]) {
        draft.value = ids;
        clearTimeout(timer);

        if (ids.length > 0) {
            timer = setTimeout(flush, pauseMs);
        }
    }

    function isChosen(id: string): boolean {
        return draft.value.includes(id);
    }

    function toggle(id: string) {
        set(
            isChosen(id)
                ? draft.value.filter((chosen) => chosen !== id)
                : [...draft.value, id],
        );
    }

    /** Tick or untick several at once, such as a region's outlets. */
    function toggleMany(ids: readonly string[], on: boolean) {
        const rest = draft.value.filter((chosen) => !ids.includes(chosen));

        set(on ? [...rest, ...ids] : rest);
    }

    function toggleAll() {
        set(
            draft.value.length >= options.value.length
                ? []
                : options.value.map((option) => option.id),
        );
    }

    /** Back to the default, All, at once. */
    function reset() {
        draft.value = options.value.map((option) => option.id);
        flush();
    }

    function clear() {
        set([]);
    }

    onBeforeUnmount(flush);

    return {
        draft,
        hydrate,
        flush,
        isChosen,
        toggle,
        toggleMany,
        toggleAll,
        reset,
        clear,
    };
}
