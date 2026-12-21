import { describe, expect, it } from 'vitest';
import {
    compareHover,
    compareLine,
    comparisonColumn,
    comparisonName,
    noComparisonText,
    partialComparisonText,
    compareModes,
    comparePillText,
    compareRangeFor,
    defaultAlign,
    matchMoves,
    matchText,
    previousDays,
    previousIsYear,
    shownMode,
} from './compare-filter';
import type { CompareAlign, CompareMode, Comparison } from './compare-filter';
import type { DateRange } from './date-range';
import { parseIsoDate, toIsoDate } from './date-range';

/** The Guidelines' examples run on Mon, 2 Nov 2026. */
const today = parseIsoDate('2026-11-02')!;

function range(start: string, end: string = start): DateRange {
    return { start: parseIsoDate(start)!, end: parseIsoDate(end)! };
}

function iso(r: DateRange): [string, string] {
    return [toIsoDate(r.start), toIsoDate(r.end)];
}

function compared(mode: CompareMode, period: DateRange, align: CompareAlign, on: Date = today): [string, string] {
    return iso(compareRangeFor(mode, period, period, align, on));
}

const last28 = range('2026-10-06', '2026-11-02');

describe('compareRangeFor (§6.2)', () => {
    it('compares one day with the same weekday last week, or the day before (D11)', () => {
        const day = range('2026-11-02');

        expect(compared('previous', day, 'weekday')).toEqual(['2026-10-26', '2026-10-26']);
        expect(compared('previous', day, 'date')).toEqual(['2026-11-01', '2026-11-01']);
    });

    it('moves a range back by whole weeks, or as many days just before', () => {
        expect(compared('previous', last28, 'weekday')).toEqual(['2026-09-08', '2026-10-05']);
        expect(compared('previous', last28, 'date')).toEqual(['2026-09-08', '2026-10-05']);

        const tenDays = range('2026-10-24', '2026-11-02');

        expect(compared('previous', tenDays, 'weekday')).toEqual(['2026-10-10', '2026-10-19']);
        expect(compared('previous', tenDays, 'date')).toEqual(['2026-10-14', '2026-10-23']);
    });

    it('compares This Month with the same weekdays four weeks earlier, or the same dates last month', () => {
        const on = parseIsoDate('2026-11-12')!;
        const thisMonth = range('2026-11-01', '2026-11-12');

        expect(compared('previous', thisMonth, 'weekday', on)).toEqual(['2026-10-04', '2026-10-15']);
        expect(compared('previous', thisMonth, 'date', on)).toEqual(['2026-10-01', '2026-10-12']);
    });

    it('moves whole months back by whole weeks, or to as many months before (HITL 38)', () => {
        const september = range('2026-09-01', '2026-09-30');

        expect(compared('previous', september, 'weekday')).toEqual(['2026-07-28', '2026-08-26']);
        expect(compared('previous', september, 'date')).toEqual(['2026-08-01', '2026-08-31']);
        expect(compared('previous', range('2026-06-01', '2026-08-31'), 'weekday')).toEqual([
            '2026-02-23',
            '2026-05-25',
        ]);
        expect(compared('previous', range('2026-07-01', '2026-09-30'), 'date')).toEqual(['2026-04-01', '2026-06-30']);
        expect(compared('year', september, 'weekday')).toEqual(['2025-09-01', '2025-09-30']);
    });

    it('matches Previous Year by ISO week and weekday (D7), or by date', () => {
        expect(compared('year', last28, 'weekday')).toEqual(['2025-10-07', '2025-11-03']);
        expect(compared('year', last28, 'date')).toEqual(['2025-10-06', '2025-11-02']);
        expect(compared('year', range('2026-10-31'), 'weekday')).toEqual(['2025-11-01', '2025-11-01']);
        expect(compared('year', range('2026-08-03', '2026-08-09'), 'weekday')).toEqual(['2025-08-04', '2025-08-10']);
    });

    it('takes a 53rd week 52 weeks back (HITL 40), and 29 February to the 28th', () => {
        expect(compared('year', range('2027-08-23'), 'weekday')).toEqual(['2026-08-17', '2026-08-17']);
        expect(compared('year', range('2026-12-31'), 'weekday')).toEqual(['2026-01-01', '2026-01-01']);
        expect(compared('year', range('2026-12-28', '2027-01-03'), 'weekday')).toEqual(['2025-12-29', '2026-01-04']);
        expect(compared('year', range('2028-02-29'), 'date')).toEqual(['2027-02-28', '2027-02-28']);
    });

    it('is the year before where Previous Period equals Previous Year (D8)', () => {
        const on = parseIsoDate('2026-11-12')!;
        const ytd = range('2026-01-01', '2026-11-12');
        const last12 = range('2025-11-01', '2026-10-31');

        expect(previousIsYear(ytd, on)).toBe(true);
        expect(previousIsYear(last12, on)).toBe(true);
        expect(previousIsYear(range('2025-01-01', '2025-12-31'), on)).toBe(true);
        expect(previousIsYear(range('2026-01-01', '2026-01-20'), parseIsoDate('2026-01-20')!)).toBe(false);
        expect(compared('previous', ytd, 'date', on)).toEqual(compared('year', ytd, 'date', on));
        expect(compared('previous', last12, 'weekday', on)).toEqual(['2024-11-01', '2025-10-31']);
    });

    it('keeps a custom range as picked, whatever Match By says', () => {
        const custom = range('2026-01-05', '2026-01-18');

        for (const align of ['weekday', 'date'] as const) {
            expect(iso(compareRangeFor('custom', last28, custom, align, today))).toEqual(['2026-01-05', '2026-01-18']);
        }
    });
});

describe('a rolling period (the last N days, as a URL holds them)', () => {
    /** Last 91 Days on 1 Apr 2026: from 1 January, which as dates picked would be Year to Date. */
    const april = parseIsoDate('2026-04-01')!;
    const last91 = range('2026-01-01', '2026-04-01');

    it('goes back by whole weeks, or as many days, as `Compare::previousDays`', () => {
        expect(iso(previousDays(last28, 'weekday'))).toEqual(['2026-09-08', '2026-10-05']);
        expect(iso(previousDays(range('2026-10-04', '2026-11-02'), 'weekday'))).toEqual(['2026-08-30', '2026-09-28']);
        expect(iso(previousDays(range('2026-10-04', '2026-11-02'), 'date'))).toEqual(['2026-09-04', '2026-10-03']);
    });

    it('is never to date or a year, even from 1 January', () => {
        // As dates picked, the same days are Year to Date: the year before, on Exact Date, with no Previous Period.
        expect(compared('previous', last91, 'weekday', april)).toEqual(['2025-01-02', '2025-04-02']);
        expect(compareModes(last91, april)).toEqual(['year', 'custom']);
        expect(defaultAlign(last91, april)).toBe('date');

        expect(iso(compareRangeFor('previous', last91, last91, 'weekday', april, true))).toEqual(['2025-10-02', '2025-12-31']);
        expect(iso(compareRangeFor('previous', last91, last91, 'date', april, true))).toEqual(['2025-10-02', '2025-12-31']);
        expect(compareModes(last91, april, true)).toEqual(['previous', 'year', 'custom']);
        expect(shownMode('previous', last91, april, true)).toBe('previous');
        expect(previousIsYear(last91, april, true)).toBe(false);
        expect(defaultAlign(last91, april, true)).toBe('weekday');
        expect(matchMoves('previous', last91, april, true)).toBe(false);
        expect(comparePillText('previous', last91, range('2025-10-02', '2025-12-31'), 'weekday', april, true)).toBe('Previous Period');
        expect(compareLine({ mode: 'previous', align: 'weekday', period: last91, compare: range('2025-10-02', '2025-12-31'), today: april, rolling: true })).toBe(
            'vs prev 91 days',
        );
    });

    it('leaves Previous Year and a custom range as they are', () => {
        expect(iso(compareRangeFor('year', last91, last91, 'date', april, true))).toEqual(['2025-01-01', '2025-04-01']);
        expect(iso(compareRangeFor('custom', last91, range('2025-06-01', '2025-06-30'), 'weekday', april, true))).toEqual(['2025-06-01', '2025-06-30']);
    });
});

describe('the Compare menu (§6.1)', () => {
    it('hides Previous Period where it equals Previous Year (D8)', () => {
        const ytd = range('2026-01-01', '2026-11-02');

        expect(compareModes(last28, today)).toEqual(['previous', 'year', 'custom']);
        expect(compareModes(ytd, today)).toEqual(['year', 'custom']);
        expect(shownMode('previous', ytd, today)).toBe('year');
        expect(shownMode('previous', last28, today)).toBe('previous');
    });

    it('shows Match By only where it changes the dates', () => {
        expect(matchMoves('previous', last28, today)).toBe(false);
        expect(matchMoves('year', last28, today)).toBe(true);
        expect(matchMoves('previous', range('2026-11-02'), today)).toBe(true);
        expect(matchMoves('previous', range('2026-09-01', '2026-09-30'), today)).toBe(true);
        expect(matchMoves('year', range('2026-09-01', '2026-09-30'), today)).toBe(false);
        expect(matchMoves('custom', last28, today)).toBe(false);
    });

    it('opens This Month and Year to Date on Exact Date, the rest on Day of Week (HITL 39)', () => {
        expect(defaultAlign(range('2026-11-01', '2026-11-02'), today)).toBe('date');
        expect(defaultAlign(range('2026-01-01', '2026-11-02'), today)).toBe('date');
        expect(defaultAlign(last28, today)).toBe('weekday');
        expect(defaultAlign(range('2026-11-01'), today)).toBe('weekday');
        expect(defaultAlign(range('2026-10-01', '2026-10-31'), today)).toBe('weekday');
    });

    it('gives each match its dates in brackets (D6)', () => {
        expect(matchText('weekday', range('2025-10-07', '2025-11-03'))).toBe('Day of Week (7 Oct – 3 Nov 2025)');
        expect(matchText('date', range('2025-10-06', '2025-11-02'))).toBe('Exact Date (6 Oct – 2 Nov 2025)');
    });
});

describe('the Compare pill (§6.3)', () => {
    function pill(mode: CompareMode, period: DateRange, align: CompareAlign, compare?: DateRange) {
        return comparePillText(
            mode,
            period,
            compare ?? compareRangeFor(mode, period, period, align, today),
            align,
            today,
        );
    }

    it('names the comparison, with the match where Match By applies', () => {
        expect(pill('previous', last28, 'weekday')).toBe('Previous Period');
        expect(pill('year', last28, 'weekday')).toBe('Previous Year (Day of Week)');
        expect(pill('year', last28, 'date')).toBe('Previous Year (Exact Date)');
        expect(pill('previous', range('2026-11-02'), 'date')).toBe('Previous Period (Exact Date)');
        expect(pill('previous', range('2026-01-01', '2026-11-02'), 'weekday')).toBe('Previous Year (Day of Week)');
        expect(pill('custom', last28, 'weekday', range('2026-09-08', '2026-10-05'))).toBe('8 Sep – 5 Oct 2026');
    });

    it('gives the dates on hover, to the time against Today, none for a custom range', () => {
        expect(compareHover('previous', range('2026-09-08', '2026-10-05'))).toBe('8 Sep – 5 Oct 2026');
        expect(compareHover('previous', range('2026-11-05'), '12:00pm')).toBe('Thu, 5 Nov 2026 to 12:00pm');
        expect(compareHover('custom', range('2026-11-01'))).toBeNull();
    });
});

describe('the KPI comparison line (§7)', () => {
    function line(mode: CompareMode, period: DateRange, align: CompareAlign = 'weekday', custom?: DateRange): string {
        return compareLine(of(mode, period, align, custom));
    }

    it('names a preset’s comparison by its relation (§7.1)', () => {
        const day = range('2026-11-02');
        const yesterday = range('2026-11-01');

        expect(line('previous', day)).toBe('vs last Monday');
        expect(line('previous', day, 'date')).toBe('vs yesterday');
        expect(line('year', day)).toBe('vs same day last year');
        expect(line('previous', yesterday)).toBe('vs last Sunday');
        expect(line('previous', yesterday, 'date')).toBe('vs the day before');
        expect(line('previous', last28)).toBe('vs prev 28 days');
        expect(line('year', last28, 'date')).toBe('vs same 28 days last year');
        expect(line('previous', range('2026-11-01', '2026-11-02'), 'date')).toBe('vs same days last month');
        expect(line('previous', range('2026-10-01', '2026-10-31'), 'date')).toBe('vs prev month');
        expect(line('year', range('2026-10-01', '2026-10-31'))).toBe('vs same month last year');
        expect(line('previous', range('2026-01-01', '2026-11-02'), 'date')).toBe('vs same days last year');
        expect(line('year', range('2025-11-01', '2026-10-31'))).toBe('vs prev 12 months');
    });

    it('dates a dated period’s comparison (§7.2)', () => {
        expect(line('previous', range('2026-10-31'))).toBe('vs Sat, 24 Oct 2026');
        expect(line('previous', range('2026-10-31'), 'date')).toBe('vs Fri, 30 Oct 2026');
        expect(line('year', range('2026-10-31'))).toBe('vs Sat, 1 Nov 2025');
        expect(line('previous', range('2026-08-03', '2026-08-09'))).toBe('vs 27 Jul – 2 Aug 2026');
        expect(line('year', range('2026-08-03', '2026-08-09'))).toBe('vs 4–10 Aug 2025');
        expect(line('previous', range('2026-09-01', '2026-09-30'), 'date')).toBe('vs Aug 2026');
        expect(line('previous', range('2026-09-01', '2026-09-30'))).toBe('vs 28 Jul – 26 Aug 2026');
        expect(line('year', range('2026-09-01', '2026-09-30'))).toBe('vs Sep 2025');
        expect(line('previous', range('2025-01-01', '2025-12-31'))).toBe('vs 2024');
    });

    it('dates a to-date or whole-month comparison matched by Day of Week', () => {
        expect(line('previous', range('2026-11-01', '2026-11-02'))).toBe('vs 4–5 Oct 2026');
        expect(line('previous', range('2026-10-01', '2026-10-31'))).toBe('vs 27 Aug – 26 Sep 2026');
        expect(line('previous', range('2026-01-01', '2026-11-02'))).toBe('vs 2 Jan – 3 Nov 2025');
    });

    it('dates a custom range', () => {
        expect(line('custom', last28, 'weekday', range('2026-09-08', '2026-10-05'))).toBe('vs 8 Sep – 5 Oct 2026');
        expect(line('custom', last28, 'weekday', range('2026-11-01'))).toBe('vs Sun, 1 Nov 2026');
    });

    it('says when the comparison has no figures (§7.3)', () => {
        expect(noComparisonText(of('previous', range('2025-01-01', '2025-12-31')))).toBe('No data for 2024');
        expect(noComparisonText(of('previous', last28))).toBe('No data for prev 28 days');
    });

    it('says when the comparison has part of its figures (§7.3)', () => {
        const compare = range('2024-12-01', '2025-01-31');

        expect(partialComparisonText(compare, '2025-01-01')).toBe('Data from 1 Jan 2025 only');
        expect(partialComparisonText(compare, '2024-06-01')).toBeNull();
        expect(partialComparisonText(compare, '2025-03-01')).toBeNull();
        expect(partialComparisonText(compare, null)).toBeNull();
    });
});

describe('legends and columns (§8)', () => {
    it('name the comparison as the pill, without brackets; a custom range by its dates, or Comparison', () => {
        const custom = range('2026-09-08', '2026-10-05');

        expect(comparisonName(of('year', last28, 'date'))).toBe('Previous Year');
        expect(comparisonName(of('previous', range('2026-01-01', '2026-11-02')))).toBe('Previous Year');
        expect(comparisonName(of('custom', last28, 'weekday', custom))).toBe('8 Sep – 5 Oct 2026');
        expect(comparisonColumn(of('previous', last28))).toBe('Previous Period');
        expect(comparisonColumn(of('custom', last28, 'weekday', custom))).toBe('Comparison');
    });
});

function of(mode: CompareMode, period: DateRange, align: CompareAlign = 'weekday', custom?: DateRange): Comparison {
    return {
        mode,
        align,
        period,
        compare: custom ?? compareRangeFor(mode, period, period, align, today),
        today,
    };
}
