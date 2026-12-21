import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    FILTERS_LOADING_DELAY_MS,
    filtersVisitCallbacks,
    useFiltersLoading,
} from '@/composables/useFiltersLoading';

describe('filtersVisitCallbacks', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('shows nothing for a quick reply', () => {
        const visit = filtersVisitCallbacks();
        const loading = useFiltersLoading();

        visit.onStart();
        vi.advanceTimersByTime(FILTERS_LOADING_DELAY_MS - 50);
        visit.onFinish();
        vi.advanceTimersByTime(FILTERS_LOADING_DELAY_MS);

        expect(loading.value).toBe(false);
    });

    it('says it is loading after the delay, until the last visit finishes', () => {
        const loading = useFiltersLoading();
        const first = filtersVisitCallbacks();
        const second = filtersVisitCallbacks();

        first.onStart();
        vi.advanceTimersByTime(FILTERS_LOADING_DELAY_MS);
        expect(loading.value).toBe(true);

        // A further tick replaces the visit: the first one finishes, cancelled.
        second.onStart();
        first.onFinish();
        expect(loading.value).toBe(true);

        second.onFinish();
        expect(loading.value).toBe(false);
    });
});
