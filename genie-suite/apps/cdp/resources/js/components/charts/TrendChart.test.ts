import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import TrendChart from '@/components/charts/TrendChart.vue';

const points = ['6 Oct', '7 Oct', '8 Oct'].map((label) => ({ label, name: label }));

function chart(zero?: boolean) {
    return mount(TrendChart, {
        props: {
            points,
            lines: [{ key: 'band', label: 'Active', color: 'var(--series-1)', values: [50, 120, 200], format: String }],
            axisLabel: (value: number) => String(value),
            label: 'Active Members each day of the chosen dates',
            ...(zero === undefined ? {} : { zero }),
        },
    });
}

/** The left axis's labels, as the chart places them: their values, lowest first. */
const axis = (wrapper: ReturnType<typeof chart>): number[] =>
    wrapper
        .findAll('.trend-ylab:not(.trend-ylab--right)')
        .map((label) => Number(label.text()))
        .sort((a, b) => a - b);

describe('the trend chart', () => {
    it('frames its values: the axis starts near the lowest, not at 0', () => {
        expect(axis(chart())[0]).toBeGreaterThan(0);
        expect(axis(chart())[0]).toBeLessThanOrEqual(50);
    });

    it('keeps 0 at the foot of its axis when asked (v1.1 `zero:true`), still above the highest', () => {
        const labels = axis(chart(true));

        expect(labels[0]).toBe(0);
        expect(labels.at(-1)).toBeGreaterThanOrEqual(200);
    });
});
