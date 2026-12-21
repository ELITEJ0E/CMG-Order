import { describe, expect, it } from 'vitest';
import {
    formatCompactCurrency,
    formatCompactNumber,
    formatCurrency,
    formatDurationMmSs,
    formatDurationMmSsFromMinutes,
    formatNumber,
    formatPercent,
    formatRinggit,
    formatSignedCompactCurrency,
    formatSignedDurationMmSs,
    formatSignedPercent,
    formatWeekday,
} from '@/lib/format';

describe('formatNumber', () => {
    it('matches PHP number_format thousands grouping', () => {
        expect(formatNumber(1234567, 0)).toBe('1,234,567');
        expect(formatNumber(1234.5, 2)).toBe('1,234.50');
        expect(formatNumber(-1234.5, 1)).toBe('-1,234.5');
    });

    it('renders null/undefined as an em dash', () => {
        expect(formatNumber(null)).toBe('—');
        expect(formatNumber(undefined)).toBe('—');
    });
});

describe('formatCurrency', () => {
    it('prefixes RM and defaults to 2 decimals', () => {
        expect(formatCurrency(25.5)).toBe('RM 25.50');
        expect(formatCurrency(150.75)).toBe('RM 150.75');
        expect(formatCurrency(null)).toBe('—');
    });
});

describe('formatRinggit', () => {
    it('keeps two decimals under RM1,000 when the value is not whole', () => {
        expect(formatRinggit(142.1)).toBe('RM 142.10');
    });

    it('rounds at or above RM1,000', () => {
        expect(formatRinggit(5624.8)).toBe('RM 5,625');
    });
});

describe('formatCompactNumber', () => {
    it('reads millions and thousands to one decimal', () => {
        expect(formatCompactNumber(84_200_000)).toBe('84.2M');
        expect(formatCompactNumber(25_273)).toBe('25.3k');
        expect(formatCompactNumber(940)).toBe('940');
        expect(formatCompactNumber(null)).toBe('—');
    });
});

describe('formatCompactCurrency', () => {
    it('abbreviates values at or above 1000', () => {
        expect(formatCompactCurrency(12345, 1)).toBe('RM 12.3k');
        expect(formatCompactCurrency(12345)).toBe('RM 12k');
    });

    it('leaves sub-1000 values unabbreviated', () => {
        expect(formatCompactCurrency(500)).toBe('RM 500');
        expect(formatCompactCurrency(null)).toBe('—');
    });
});

describe('formatSignedCompactCurrency', () => {
    it('signs positive and negative deltas', () => {
        expect(formatSignedCompactCurrency(1500)).toBe('+RM 2k');
        expect(formatSignedCompactCurrency(-1500)).toBe('-RM 2k');
        expect(formatSignedCompactCurrency(500)).toBe('+RM 500');
        expect(formatSignedCompactCurrency(-500)).toBe('-RM 500');
        expect(formatSignedCompactCurrency(null)).toBe('—');
    });
});

describe('formatPercent', () => {
    it('defaults to 1 decimal with a % suffix', () => {
        expect(formatPercent(55.5)).toBe('55.5%');
        expect(formatPercent(null)).toBe('—');
    });
});

describe('formatSignedPercent', () => {
    it('signs positive growth but not negative', () => {
        expect(formatSignedPercent(20)).toBe('+20.0%');
        expect(formatSignedPercent(-5.25)).toBe('-5.3%');
        expect(formatSignedPercent(null)).toBe('—');
    });
});

describe('formatDurationMmSs', () => {
    it('formats seconds as unbounded minutes and zero-padded seconds', () => {
        expect(formatDurationMmSs(720)).toBe('12:00');
        expect(formatDurationMmSs(65)).toBe('1:05');
        expect(formatDurationMmSs(8)).toBe('0:08');
        expect(formatDurationMmSs(5400)).toBe('90:00');
        expect(formatDurationMmSs(null)).toBe('—');
    });
});

describe('formatDurationMmSsFromMinutes', () => {
    it('converts decimal minutes to mm:ss', () => {
        expect(formatDurationMmSsFromMinutes(12)).toBe('12:00');
        expect(formatDurationMmSsFromMinutes(12.5)).toBe('12:30');
        expect(formatDurationMmSsFromMinutes(0.13)).toBe('0:08');
        expect(formatDurationMmSsFromMinutes(null)).toBe('—');
    });
});

describe('formatSignedDurationMmSs', () => {
    it('signs duration deltas in mm:ss', () => {
        expect(formatSignedDurationMmSs(12)).toBe('+0:12');
        expect(formatSignedDurationMmSs(-65)).toBe('-1:05');
        expect(formatSignedDurationMmSs(null)).toBe('—');
    });
});

describe('formatWeekday', () => {
    it("names a day's weekday on the reader's own calendar, not UTC's", () => {
        // 2026-10-16 is a Friday wherever the reader is.
        expect(formatWeekday('2026-10-16')).toBe(
            new Date(2026, 9, 16).toLocaleDateString([], { weekday: 'long' }),
        );
    });
});
