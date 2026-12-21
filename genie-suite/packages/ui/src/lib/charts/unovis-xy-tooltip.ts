/** Shared Unovis XY crosshair/tooltip plumbing for Midfi `.midfi-nc-tip` HTML. */

export const MIDFI_XY_TOOLTIP = {
    horizontalPlacement: 'auto' as const,
    verticalPlacement: 'top' as const,
    verticalShift: 12,
};

export const MIDFI_XY_CROSSHAIR = {
    duration: 0,
    hideWhenFarFromPointer: false,
    visibilityThreshold: 0,
    circleRadius: 3,
};

type DatumWithX = { x: number };

/**
 * Unwrap a Unovis crosshair payload (`raw` or `{ data }`) and fall back to
 * series lookup by x when needed.
 */
export function resolveUnovisDatum<T extends DatumWithX>(
    raw: unknown,
    xValue: number | Date | undefined,
    series: readonly T[],
    isDatum: (value: unknown) => value is T,
): T | undefined {
    if (isDatum(raw)) {
        return raw;
    }

    if (raw && typeof raw === 'object' && 'data' in raw) {
        const nested = (raw as { data: unknown }).data;

        if (isDatum(nested)) {
            return nested;
        }
    }

    if (xValue === undefined || xValue === null) {
        return undefined;
    }

    const n = typeof xValue === 'number' ? xValue : xValue.valueOf();

    if (!Number.isFinite(n)) {
        return undefined;
    }

    return series.find((datum) => datum.x === n);
}

/** Build a Unovis crosshair `template` that renders Midfi tooltip HTML. */
export function midfiXyTooltipTemplate<T>(
    resolve: (raw: unknown, xValue: number | Date) => T | undefined,
    toHtml: (datum: T) => string,
    shouldShow?: (datum: T) => boolean,
): (raw: unknown, xValue: number | Date) => string {
    return (raw, xValue) => {
        const datum = resolve(raw, xValue);

        if (!datum) {
            return '';
        }

        if (shouldShow && !shouldShow(datum)) {
            return '';
        }

        return toHtml(datum);
    };
}
