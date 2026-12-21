import { describe, expect, it } from 'vitest';
import {
    midfiXyTooltipTemplate,
    resolveUnovisDatum,
} from './unovis-xy-tooltip';

type SampleDatum = {
    x: number;
    label: string;
    value: number;
};

const series: SampleDatum[] = [
    { x: 0, label: 'Mon', value: 10 },
    { x: 1, label: 'Tue', value: 20 },
];

function isSampleDatum(value: unknown): value is SampleDatum {
    return (
        value !== null &&
        typeof value === 'object' &&
        'x' in value &&
        'label' in value &&
        'value' in value
    );
}

describe('resolveUnovisDatum', () => {
    it('returns a raw datum when it matches the predicate', () => {
        const datum = series[0];

        expect(
            resolveUnovisDatum(datum, undefined, series, isSampleDatum),
        ).toBe(datum);
    });

    it('unwraps nested Unovis { data } payloads', () => {
        const datum = series[1];

        expect(
            resolveUnovisDatum({ data: datum }, undefined, series, isSampleDatum),
        ).toBe(datum);
    });

    it('falls back to series lookup by x', () => {
        expect(resolveUnovisDatum({}, 1, series, isSampleDatum)).toBe(series[1]);
    });

    it('returns undefined when x is not in the series', () => {
        expect(resolveUnovisDatum({}, 99, series, isSampleDatum)).toBeUndefined();
    });
});

describe('midfiXyTooltipTemplate', () => {
    const template = midfiXyTooltipTemplate(
        (raw, xValue) => resolveUnovisDatum(raw, xValue, series, isSampleDatum),
        (datum) => `<tip>${datum.label}:${datum.value}</tip>`,
        (datum) => datum.value > 0,
    );

    it('renders HTML for a resolved datum', () => {
        expect(template(series[0], 0)).toBe('<tip>Mon:10</tip>');
    });

    it('returns an empty string when shouldShow rejects the datum', () => {
        const hidden = midfiXyTooltipTemplate(
            (raw, xValue) =>
                resolveUnovisDatum(raw, xValue, series, isSampleDatum),
            (datum) => `<tip>${datum.label}</tip>`,
            () => false,
        );

        expect(hidden(series[0], 0)).toBe('');
    });
});
