import { describe, expect, it } from 'vitest';
import {
    buildAxisTicks,
    buildRangeAxisTicks,
    formatAxisCurrency,
    formatCompactCount,
    scaleRateToBarDomain,
} from './chart-axis';

describe('buildAxisTicks', () => {
    it('returns nice descending ticks covering the max value', () => {
        expect(buildAxisTicks(220_000)).toEqual([300000, 200000, 100000, 0]);
    });

    it('returns a single zero tick when max is zero', () => {
        expect(buildAxisTicks(0)).toEqual([0]);
    });

    it('uses a smaller step for modest maxima', () => {
        expect(buildAxisTicks(150)).toEqual([150, 100, 50, 0]);
    });
});

describe('buildRangeAxisTicks', () => {
    it('covers a zoomed duration range with nice ticks', () => {
        expect(buildRangeAxisTicks(10.2, 12.8)).toEqual([13, 12, 11, 10]);
    });

    it('returns the single value when min equals max', () => {
        expect(buildRangeAxisTicks(11.5, 11.5)).toEqual([11.5]);
    });
});

describe('scaleRateToBarDomain', () => {
    it('maps 0, 50, and 100 percent across the bar domain', () => {
        expect(scaleRateToBarDomain(0, 1000)).toBe(0);
        expect(scaleRateToBarDomain(50, 1000)).toBe(500);
        expect(scaleRateToBarDomain(100, 1000)).toBe(1000);
    });

    it('clamps out-of-range rates and handles invalid input', () => {
        expect(scaleRateToBarDomain(-10, 1000)).toBe(0);
        expect(scaleRateToBarDomain(150, 1000)).toBe(1000);
        expect(scaleRateToBarDomain(Number.NaN, 1000)).toBe(0);
        expect(scaleRateToBarDomain(50, 0)).toBe(0);
    });
});

describe('formatCompactCount', () => {
    it('formats thousands and millions', () => {
        expect(formatCompactCount(1_500_000)).toBe('1.5M');
        expect(formatCompactCount(12_000)).toBe('12k');
    });
});

describe('formatAxisCurrency', () => {
    it('formats millions', () => {
        expect(formatAxisCurrency(1_500_000)).toBe('RM1.5M');
        expect(formatAxisCurrency(2_000_000)).toBe('RM2M');
    });

    it('formats thousands', () => {
        expect(formatAxisCurrency(120_000)).toBe('RM120k');
    });

    it('formats small values and zero', () => {
        expect(formatAxisCurrency(0)).toBe('RM0');
        expect(formatAxisCurrency(42)).toBe('RM42');
    });
});
