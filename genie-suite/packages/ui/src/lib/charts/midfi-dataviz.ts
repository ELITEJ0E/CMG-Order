/**
 * Midfi dataviz palette helpers for chart libraries that need concrete colors.
 * CSS tokens remain source of truth; indigo is interactive-only (never data marks).
 */
import { getCssVar } from './css-var';

/** Whether a change is good, bad or neither for the business; colours deltas and spark lines. */
export type Sentiment = 'good' | 'warn' | 'neutral';

/** Primary series (current period) — violet. */
export function midfiBar(element: Element | null = null): string {
    return getCssVar('--midfi-color-dataviz-bar', '#7c3aed', element);
}

/** Primary series (previous / compare) — violet pale. */
export function midfiBar2(element: Element | null = null): string {
    return getCssVar('--midfi-color-dataviz-bar2', '#d8b4fe', element);
}

/** Secondary series (current) — cyan. */
export function midfiBarC(element: Element | null = null): string {
    return getCssVar('--midfi-color-dataviz-barc', '#0891b2', element);
}

/** Secondary series (previous) — cyan pale. */
export function midfiBarC2(element: Element | null = null): string {
    return getCssVar('--midfi-color-dataviz-barc2', '#a5f3fc', element);
}

/** Neutral sparkline stroke. */
export function midfiSpark(element: Element | null = null): string {
    return getCssVar('--midfi-color-dataviz-spark', '#98a0b8', element);
}

/** Sparkline stroke by KPI compare sentiment (Midfi shell.js). */
export function midfiSparkSentiment(
    sentiment: Sentiment,
    element: Element | null = null,
): string {
    if (sentiment === 'good') {
        return getCssVar('--midfi-color-success-mark', '#0fb07a', element);
    }

    if (sentiment === 'warn') {
        return getCssVar('--midfi-color-error-mark', '#e11d48', element);
    }

    return getCssVar('--midfi-color-dataviz-spark', '#98a0b8', element);
}

export const MIDFI_SERIES = {
    bar: 'var(--midfi-color-dataviz-bar)',
    bar2: 'var(--midfi-color-dataviz-bar2)',
    barc: 'var(--midfi-color-dataviz-barc)',
    barc2: 'var(--midfi-color-dataviz-barc2)',
    spark: 'var(--midfi-color-dataviz-spark)',
} as const;
