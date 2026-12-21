/**
 * Resolve a CSS custom property from the document (or a scoped element).
 * Prefer this over hardcoded hex when chart libs need a concrete color string —
 * tokens stay in CSS (`midfi.tokens.css` / bridge); JS only reads them.
 */
export function getCssVar(
    name: string,
    fallback = '',
    element: Element | null = null,
): string {
    const el =
        element ??
        (typeof document !== 'undefined' ? document.documentElement : null);

    if (!el) {
        return fallback;
    }

    const value = getComputedStyle(el).getPropertyValue(name).trim();

    return value || fallback;
}

/** Midfi categorical slots d1…d5 from CSS — cycle for series indexes. */
const MIDFI_CAT_VARS = [
    '--midfi-color-dataviz-d1',
    '--midfi-color-dataviz-d2',
    '--midfi-color-dataviz-d3',
    '--midfi-color-dataviz-d4',
    '--midfi-color-dataviz-d5',
] as const;

const MIDFI_CAT_FALLBACKS = [
    '#6d28d9',
    '#0891b2',
    '#c026d3',
    '#155e75',
    '#64748b',
] as const;

export function midfiCat(
    index: number,
    element: Element | null = null,
): string {
    const i =
        ((index % MIDFI_CAT_VARS.length) + MIDFI_CAT_VARS.length) %
        MIDFI_CAT_VARS.length;

    return getCssVar(MIDFI_CAT_VARS[i], MIDFI_CAT_FALLBACKS[i], element);
}
