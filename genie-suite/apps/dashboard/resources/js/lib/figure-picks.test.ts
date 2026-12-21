import { describe, expect, it } from 'vitest';
import { figureSides, metricAxis, togglePick } from '@/lib/figure-picks';

/** Outlet Details' figures, by the prototype's units. */
const UNIT: Record<string, string> = {
    net: 'rm',
    gp: 'rm',
    orders: 'num',
    aov: 'rm2',
};
const axisOf = (key: string) => UNIT[key];

describe('figureSides', () => {
    it('puts the first unit on the left and the next on the right', () => {
        expect(figureSides(['orders', 'net', 'gp'], axisOf)).toEqual({
            left: ['orders'],
            right: ['net', 'gp'],
            third: [],
        });
    });

    it('has no right axis while every figure shares one unit', () => {
        expect(figureSides(['net', 'gp'], axisOf)).toEqual({
            left: ['net', 'gp'],
            right: [],
            third: [],
        });
    });

    it('puts a third unit on the outer right axis', () => {
        expect(figureSides(['net', 'orders', 'aov', 'gp'], axisOf)).toEqual({
            left: ['net', 'gp'],
            right: ['orders'],
            third: ['aov'],
        });
    });
});

describe('togglePick', () => {
    it('adds a figure in the same unit or a second unit', () => {
        expect(togglePick(['net'], 'gp', axisOf)).toEqual(['net', 'gp']);
        expect(togglePick(['net', 'gp'], 'orders', axisOf)).toEqual([
            'net',
            'gp',
            'orders',
        ]);
    });

    it('drops the right axis for a third unit', () => {
        expect(togglePick(['net', 'orders', 'gp'], 'aov', axisOf)).toEqual([
            'net',
            'gp',
            'aov',
        ]);
    });

    it('keeps every figure on three scales', () => {
        expect(togglePick(['net', 'orders', 'gp'], 'aov', axisOf, 3)).toEqual([
            'net',
            'orders',
            'gp',
            'aov',
        ]);
    });

    it('drops the last scale for a unit past the scales allowed', () => {
        const fourth = (key: string) => (key === 'x' ? 'pct' : axisOf(key));

        expect(togglePick(['net', 'orders', 'aov'], 'x', fourth, 3)).toEqual([
            'net',
            'orders',
            'x',
        ]);
    });

    it('takes a figure off, but never the last one', () => {
        expect(togglePick(['net', 'orders'], 'net', axisOf)).toEqual([
            'orders',
        ]);
        expect(togglePick(['net'], 'net', axisOf)).toEqual(['net']);
    });
});

describe('metricAxis', () => {
    it('keeps an average apart from the totals it is worked out from', () => {
        expect(metricAxis('netSales')).toBe('currency');
        expect(metricAxis('aov')).toBe('average');
        expect(metricAxis('orders')).toBe('count');
    });
});
