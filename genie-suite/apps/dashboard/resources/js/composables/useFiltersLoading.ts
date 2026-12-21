import { readonly, ref } from 'vue';
import type { Ref } from 'vue';

/** How long a filter change may take before the page says it is loading. */
export const FILTERS_LOADING_DELAY_MS = 250;

const loading = ref(false);
let timer: ReturnType<typeof setTimeout> | null = null;
let inFlight = 0;

/**
 * Visit callbacks for a filter change (HITL 11). The page keeps its figures
 * until the new ones arrive; if none have after 250ms, `useFiltersLoading`
 * turns on, so the shell dims the cards and runs a thin bar under the top
 * bar. A quick reply shows nothing, and the filters stay usable throughout.
 * A visit that replaces another (a further tick) keeps the state on.
 */
export function filtersVisitCallbacks() {
    return {
        onStart() {
            inFlight++;
            timer ??= setTimeout(() => {
                loading.value = true;
            }, FILTERS_LOADING_DELAY_MS);
        },
        onFinish() {
            inFlight = Math.max(0, inFlight - 1);

            if (inFlight === 0) {
                if (timer !== null) {
                    clearTimeout(timer);
                    timer = null;
                }

                loading.value = false;
            }
        },
    };
}

/** True while a filter change has been loading for longer than 250ms. */
export function useFiltersLoading(): Readonly<Ref<boolean>> {
    return readonly(loading);
}
