import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { __ } from '@/i18n';
import {
    comparisonColumn,
    comparisonName,
    comparisonOf,
    noComparisonText,
} from '@/lib/compare-filter';

/**
 * What the page's period is compared with, and how each place names it
 * (Period and Comparison Guidelines §7, §8): the KPI cards' line, a chart
 * legend ("Previous Year", or a custom range's dates), a table column
 * ("Comparison" for a custom range), and the line where the comparison has
 * no figures ("No data for 2024").
 */
export function useComparison() {
    const { filters, today } = useDashboardFilters();
    const page = usePage();

    const comparison = computed(() =>
        filters.value ? comparisonOf(filters.value, today.value) : null,
    );

    const legend = computed(() =>
        comparison.value
            ? __(comparisonName(comparison.value))
            : __('Previous Period'),
    );

    const column = computed(() =>
        comparison.value
            ? __(comparisonColumn(comparison.value))
            : __('Previous Period'),
    );

    const noData = computed(() =>
        comparison.value ? noComparisonText(comparison.value) : null,
    );

    const dataFrom = computed(() => page.props.dataFrom ?? null);

    return { comparison, legend, column, noData, dataFrom };
}
