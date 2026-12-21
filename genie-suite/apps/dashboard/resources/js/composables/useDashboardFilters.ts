import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { filtersVisitCallbacks } from '@/composables/useFiltersLoading';
import { filtersEqual, filtersHref } from '@/lib/dashboard-filters';
import { parseIsoDate, startOfDay } from '@/lib/date-range';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';

/**
 * The page's scope: the filters it was rendered with, the tenant's defaults, and
 * how to change them. Every page carries its own filter row (IA v0.3: scope
 * controls are not in the shell), so this is shared by the row and by links.
 */
export function useDashboardFilters() {
    const page = usePage<{
        filters?: DashboardFilterState;
        filterOptions?: DashboardFilterOptions;
        defaultFilters?: DashboardFilterState;
    }>();

    const filters = computed(() => page.props.filters ?? null);
    const filterOptions = computed(() => page.props.filterOptions ?? null);
    const defaultFilters = computed(() => page.props.defaultFilters ?? null);

    /**
     * The business date: the default period (the last 28 days) ends on it,
     * so the browser's clock and timezone never move it.
     */
    const today = computed(
        () =>
            parseIsoDate(defaultFilters.value?.endDate) ??
            startOfDay(new Date()),
    );

    /**
     * Show the page with `next`. The page's own query (`id`, `code`, `tab`,
     * `panel`) stays; only the filter keys change, except that a chart's
     * picked `interval` holds only until the period changes (hi-fi v1.2
     * Same-Store Growth Trend). A slow reply shows the shell's own way
     * (`useFiltersLoading`), so Inertia's bar stays off.
     */
    function apply(next: DashboardFilterState) {
        const current = filters.value;
        const href = filtersHref(page.url, next, defaultFilters.value);
        const periodChanged =
            next.startDate !== current?.startDate ||
            next.endDate !== current?.endDate;

        router.get(
            periodChanged ? withoutQuery(href, 'interval') : href,
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                showProgress: false,
                ...filtersVisitCallbacks(),
            },
        );
    }

    /** True when any of the given controls differs from the default. */
    function differsFromDefault(keys: (keyof DashboardFilterState)[]): boolean {
        const current = filters.value;
        const defaults = defaultFilters.value;

        if (!current || !defaults) {
            return false;
        }

        const picked = (state: DashboardFilterState) => ({
            ...defaults,
            ...Object.fromEntries(keys.map((key) => [key, state[key]])),
        });

        return !filtersEqual(picked(current), picked(defaults));
    }

    /** Put the given controls back to the default, keeping the others. */
    function reset(keys: (keyof DashboardFilterState)[]) {
        const current = filters.value;
        const defaults = defaultFilters.value;

        if (!current || !defaults) {
            return;
        }

        apply({
            ...current,
            ...Object.fromEntries(keys.map((key) => [key, defaults[key]])),
        });
    }

    /**
     * A link to another page that keeps the current scope, with any changes to
     * it (such as one outlet pinned), and the path's own query.
     */
    function href(
        path: string,
        changes?: Partial<DashboardFilterState>,
    ): string {
        const scope =
            filters.value && changes
                ? { ...filters.value, ...changes }
                : filters.value;

        return filtersHref(path, scope, defaultFilters.value);
    }

    return {
        filters,
        filterOptions,
        defaultFilters,
        today,
        apply,
        reset,
        differsFromDefault,
        href,
    };
}

/** A link without one query key. */
function withoutQuery(href: string, key: string): string {
    const url = new URL(href, window.location.origin);

    url.searchParams.delete(key);

    return `${url.pathname}${url.search}${url.hash}`;
}
