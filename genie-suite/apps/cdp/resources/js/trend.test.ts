import { describe, expect, it } from 'vitest';
import { formatDate, formatDateSpan, formatDayMonth, formatShortDate, formatYearMonth } from '@/i18n';
import { dayPoints, periodPoints } from '@/trend';

/** The month words of CDP prototype v1.1 and the Guidelines §3, as the period pill writes them: "Sep", never Intl's en-GB "Sept". */
// Intl writes a span's dash between thin spaces (U+2009).
describe('a trend\'s ticks and dates in English', () => {
    it('writes September as the pill does on the axis and in a point\'s name', () => {
        expect(dayPoints(['2026-09-09'])).toEqual([{ label: '9 Sep', name: '9 Sep 2026' }]);
        expect(periodPoints({ interval: 'week', points: [{ start: '2026-09-07', end: '2026-09-13' }] })).toEqual([{ label: '7 Sep', name: '7\u2009–\u200913 Sep 2026' }]);
    });

    it('writes every short date with the same month words', () => {
        expect(formatDayMonth('2026-09-30')).toBe('30 Sep');
        expect(formatDate('2026-09-30')).toBe('30 Sep 2026');
        expect(formatShortDate('2025-09-30', '2026-11-02')).toBe('30 Sep 2025');
        expect(formatDateSpan('2026-08-28', '2026-09-03')).toBe('28 Aug\u2009–\u20093 Sep 2026');
        expect(formatYearMonth('2026-09')).toBe('Sep 2026');
        expect(formatDayMonth('2026-10-06')).toBe('6 Oct');
    });
});
