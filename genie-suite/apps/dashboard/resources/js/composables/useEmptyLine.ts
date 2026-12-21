import { computed } from 'vue';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { __ } from '@/i18n';
import { parseIsoDate } from '@/lib/date-range';
import { periodPhrase } from '@/lib/period-filter';

/**
 * An empty list's one line (hi-fi v1.1 "one centred line naming the period
 * replaces the 0 of 0 footer and the large empty panels"): "No outlets in
 * the last 28 days.", "No channels today.". `things` is what the rows are,
 * in lower case and plural.
 */
export function useEmptyLine() {
    const phrase = usePeriodPhrase();

    return (things: string) =>
        __('No :things :period.', { things, period: phrase.value });
}

/** The page's period as a sentence ends with it: "in the last 28 days". */
export function usePeriodPhrase() {
    const { filters, today } = useDashboardFilters();

    return computed(() => {
        const start = parseIsoDate(filters.value?.startDate);
        const end = parseIsoDate(filters.value?.endDate);

        return start && end
            ? periodPhrase({ start, end }, today.value)
            : 'in this period';
    });
}

/** A column's name as its rows, for the line: "Order Type" → "order types". */
export function pluralNoun(label: string): string {
    const word = label.trim().toLowerCase();

    if (word === '') {
        return 'rows';
    }

    if (/(s|x|ch|sh)$/.test(word)) {
        return `${word}es`;
    }

    return /[^aeiou]y$/.test(word) ? `${word.slice(0, -1)}ies` : `${word}s`;
}
