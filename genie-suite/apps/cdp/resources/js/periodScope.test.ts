import { normalizeRange, parseIsoDate } from '@genie/ui/lib/period';
import type { DateRange } from '@genie/ui/lib/period';
import { router } from '@inertiajs/vue3';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { noDataNote } from '@/analytics';
import {
    comparisonColumnName,
    comparisonLegend,
    comparisonLine,
    compareExportText,
    compareName,
    createPeriodScope,
    isPeriodCompare,
    isRolling,
    openingAlign,
    periodExportText,
    periodFilterText,
    periodName,
    periodQuery,
    periodRange,
    rememberedLink,
    rememberedPeriod,
    rememberPeriod,
    todayTimeOf,
    takesPeriod,
    urlPeriodQuery,
    withPeriod,
} from '@/periodScope';
import type { AnalyticsPeriod } from '@/types/cdp';
import { setPage } from '@test/inertia';
import { periodOf } from '@test/period';

/** The examples run on as-of Mon, 2 Nov 2026, as the shared filter's. */
const today = parseIsoDate('2026-11-02')!;

function range(start: string, end: string = start): DateRange {
    return normalizeRange(parseIsoDate(start)!, parseIsoDate(end)!);
}

/** Last 91 Days on 1 Apr 2026: from 1 January, the same days as Year to Date. */
const last91FromJanuary = {
    days: 91,
    today: '2026-04-01',
    start: '2026-01-01',
    end: '2026-04-01',
    previous: { start: '2025-10-02', end: '2025-12-31' },
    compare: { mode: 'previous' as const, align: 'weekday' as const, start: '2025-10-02', end: '2025-12-31' },
};

function scopeOn(period: AnalyticsPeriod, url = '/lifecycle') {
    setPage({ url });

    return createPeriodScope(() => ({ period, firstOrderOn: '2024-01-01', asOf: period.today }));
}

const visit = { preserveScroll: true, preserveState: true };

describe('a period picked', () => {
    it('keeps a preset that rolls as its days: Last 91 Days writes 91, Last 28 Days nothing', () => {
        const scope = scopeOn(periodOf(), '/lifecycle?outlets=3');

        scope.applyPeriod(range('2026-08-04', '2026-11-02'), 'last-91-days');
        expect(router.get).toHaveBeenLastCalledWith('/lifecycle', { outlets: '3', period: '91' }, visit);

        scope.applyPeriod(range('2026-10-06', '2026-11-02'), 'last-28-days');
        expect(router.get).toHaveBeenLastCalledWith('/lifecycle', { outlets: '3' }, visit);
    });

    it('keeps the comparison: Last 7 Days on Previous Year writes 7 and year', () => {
        const scope = scopeOn(periodOf({ compare: { mode: 'year', align: 'weekday', start: '2025-10-07', end: '2025-11-03' }, query: { compare: 'year' } }));

        scope.applyPeriod(range('2026-10-27', '2026-11-02'), 'last-7-days');

        expect(router.get).toHaveBeenLastCalledWith('/lifecycle', { period: '7', compare: 'year' }, visit);
    });

    it('writes dates picked as dates, even a preset\'s: the pill still names them, but they do not roll', () => {
        const scope = scopeOn(periodOf());

        scope.applyPeriod(range('2026-08-04', '2026-11-02'));
        expect(router.get).toHaveBeenLastCalledWith('/lifecycle', { period: '2026-08-04..2026-11-02' }, visit);

        // The page the server then gives.
        const picked = periodOf({ days: 91, start: '2026-08-04', query: { period: '2026-08-04..2026-11-02' } });

        expect(periodName(picked)).toBe('Last 91 Days');
        expect(isRolling(picked)).toBe(false);
        expect(scopeOn(picked).rolling?.value).toBe(false);
    });

    it('writes the other presets and the steps as dates', () => {
        const scope = scopeOn(periodOf());

        scope.applyPeriod(range('2026-10-01', '2026-10-31'), 'last-month');
        expect(router.get).toHaveBeenLastCalledWith('/lifecycle', { period: '2026-10' }, visit);

        // This Month opens on Exact Date, its own match, so `align` is left out.
        scope.applyPeriod(range('2026-11-01', '2026-11-02'), 'this-month');
        expect(router.get).toHaveBeenLastCalledWith('/lifecycle', { period: '2026-11-01..2026-11-02' }, visit);

        scope.applyPeriod(range('2026-11-01'));
        expect(router.get).toHaveBeenLastCalledWith('/lifecycle', { period: '2026-11-01' }, visit);
    });

    it('replaces the old period and keeps the page\'s other params; an older link\'s picks move to `with`', () => {
        const scope = scopeOn(periodOf(), '/campaigns/performance/attributable-sales?outlets=3&period=91&compare=c5,a8&align=date');

        scope.applyPeriod(range('2026-10-27', '2026-11-02'), 'last-7-days');
        expect(router.get).toHaveBeenLastCalledWith('/campaigns/performance/attributable-sales', { outlets: '3', with: 'c5,a8', period: '7' }, visit);

        const year = scopeOn(periodOf(), '/vouchers/5?tab=performance&with=8&compare=year');

        year.applyCompare('previous');
        expect(router.get).toHaveBeenLastCalledWith('/vouchers/5', { tab: 'performance', with: '8' }, visit);
    });
});

describe('a comparison picked', () => {
    it('writes Previous Year, Match By and a custom range, leaving out what is the default', () => {
        const scope = scopeOn(periodOf());

        scope.applyCompare('year');
        expect(router.get).toHaveBeenLastCalledWith('/lifecycle', { compare: 'year' }, visit);

        scope.applyCompare('previous', undefined, 'date');
        expect(router.get).toHaveBeenLastCalledWith('/lifecycle', { align: 'date' }, visit);

        scope.applyCompare('custom', range('2026-09-01', '2026-09-30'));
        expect(router.get).toHaveBeenLastCalledWith('/lifecycle', { compare: '2026-09' }, visit);
    });

    it('keeps a period that rolls as its days', () => {
        const scope = scopeOn(periodOf({ days: 91, start: '2026-08-04', query: { period: '91' } }));

        scope.applyCompare('year');

        expect(router.get).toHaveBeenLastCalledWith('/lifecycle', { period: '91', compare: 'year' }, visit);
    });
});

describe('the URL\'s short form, as `Period::query()`', () => {
    const base = { rolling: false, mode: 'previous' as const, align: 'weekday' as const, custom: range('2026-09-01', '2026-09-30') };
    const last28 = range('2026-10-06', '2026-11-02');

    it('leaves the default out, and writes the last N days as digits', () => {
        expect(periodQuery({ ...base, range: last28, rolling: true }, today)).toEqual({});
        expect(periodQuery({ ...base, range: range('2026-08-04', '2026-11-02'), rolling: true }, today)).toEqual({ period: '91' });
        expect(periodQuery({ ...base, range: last28, rolling: true, align: 'date' }, today)).toEqual({ align: 'date' });
    });

    it('writes dates as a token, even the default\'s, with Match By only where it is not the period\'s own', () => {
        expect(periodQuery({ ...base, range: last28 }, today)).toEqual({ period: '2026-10-06..2026-11-02' });
        expect(periodQuery({ ...base, range: range('2026-11-01', '2026-11-02'), align: 'date' }, today)).toEqual({ period: '2026-11-01..2026-11-02' });
        expect(periodQuery({ ...base, range: range('2026-11-01', '2026-11-02') }, today)).toEqual({ period: '2026-11-01..2026-11-02', align: 'weekday' });
    });

    it('writes Previous Year as year and a custom range as its token', () => {
        expect(periodQuery({ ...base, range: last28, rolling: true, mode: 'year' }, today)).toEqual({ compare: 'year' });
        expect(periodQuery({ ...base, range: last28, rolling: true, mode: 'custom' }, today)).toEqual({ compare: '2026-09' });
    });

    it('opens This Month and Year to Date on Exact Date, the last N days and the rest on Day of Week', () => {
        expect(openingAlign(range('2026-11-01', '2026-11-02'), today, false)).toBe('date');
        expect(openingAlign(range('2026-01-01', '2026-11-02'), today, false)).toBe('date');
        expect(openingAlign(range('2026-10-06', '2026-11-02'), today, true)).toBe('weekday');
        expect(openingAlign(range('2026-10-01', '2026-10-31'), today, false)).toBe('weekday');
    });

    it('tells the period\'s compare from an older link\'s picks', () => {
        expect(isPeriodCompare('year')).toBe(true);
        expect(isPeriodCompare('2026-09')).toBe(true);
        expect(isPeriodCompare('2026-09-01..2026-09-14')).toBe(true);
        expect(isPeriodCompare('5,8')).toBe(false);
        expect(isPeriodCompare('c5,a8')).toBe(false);
        expect(isPeriodCompare('2026')).toBe(false);
    });
});

describe('what the period reads as', () => {
    it('names the period as asked, a cut one too, and reads the URL for whether it rolls', () => {
        const cut = periodOf({ start: '2026-10-20', cut: true, firstDay: '2026-10-20', previous: null });

        expect(periodName(cut)).toBe('Last 28 Days');
        expect(periodRange(cut)).toEqual(range('2026-10-06', '2026-11-02'));
        expect(isRolling(periodOf())).toBe(true);
        expect(isRolling(periodOf({ query: { period: '91' } }))).toBe(true);
        expect(isRolling(periodOf({ query: { period: '2026-10' } }))).toBe(false);
        expect(periodName(periodOf({ days: 31, start: '2026-10-01', end: '2026-10-31', query: { period: '2026-10' } }))).toBe('Last Month');
        expect(periodName(periodOf({ days: 30, start: '2026-09-01', end: '2026-09-30', query: { period: '2026-09' } }))).toBe('Sep 2026');
    });

    it('says the period and its comparison for the export in the pill\'s words, a range named by its days once', () => {
        const september = periodOf({
            today: '2026-10-06',
            start: '2026-09-09',
            end: '2026-10-06',
            previous: { start: '2026-08-12', end: '2026-09-08' },
            compare: { mode: 'previous', align: 'weekday', start: '2026-08-12', end: '2026-09-08' },
        });

        // "Sep", as the pill writes it, not Intl's en-GB "Sept".
        expect(periodExportText(september)).toBe('Last 28 Days (9 Sep – 6 Oct 2026)');
        expect(compareExportText(september)).toBe('Previous Period (12 Aug – 8 Sep 2026)');

        const picked = periodOf({ days: 21, start: '2026-09-10', end: '2026-09-30', query: { period: '2026-09-10..2026-09-30' } });

        expect(periodExportText(picked)).toBe('10–30 Sep 2026');
        expect(periodExportText(periodOf({ days: 30, start: '2026-09-01', end: '2026-09-30', query: { period: '2026-09' } }))).toBe('Sep 2026 (1–30 Sep 2026)');
        expect(compareExportText(periodOf({ previous: null }))).toBeNull();
    });

    it('notes a custom compare wholly before the first order as having no data', () => {
        // The server keeps it as asked (Period::from), so there is no period before to compare with.
        const before = periodOf({
            start: '2026-10-19',
            end: '2026-10-25',
            firstDay: '2025-06-12',
            dayBefore: null,
            previous: null,
            compare: { mode: 'custom', align: 'date', start: '2024-01-01', end: '2024-01-07' },
        });

        expect(noDataNote(before)).toBe('No data for 1–7 Jan 2024');
        expect(noDataNote(periodOf())).toBeNull();
    });

    it('notes the first order\'s day in the pill\'s words, "Sep" not Intl\'s "Sept"', () => {
        const cut = periodOf({ firstDay: '2026-09-20', previous: null, compare: { mode: 'year', align: 'date', start: '2025-09-01', end: '2025-09-28' } });
        const before = periodOf({ firstDay: '2026-09-20', previous: null, compare: { mode: 'custom', align: 'date', start: '2026-09-01', end: '2026-09-07' } });

        expect(noDataNote(cut)).toBe('No data for 1–28 Sep 2025');
        expect(noDataNote({ ...before, compare: { ...before.compare, end: '2026-09-25' } })).toBe('Data from 20 Sep 2026 only');
    });

    it('names the comparison in a trend\'s key and a breakdown\'s column (Guidelines §8)', () => {
        const year = periodOf({ compare: { mode: 'year', align: 'weekday', start: '2025-10-07', end: '2025-11-03' } });
        const custom = periodOf({ compare: { mode: 'custom', align: 'weekday', start: '2026-09-01', end: '2026-09-14' } });

        expect([comparisonLegend(periodOf()), comparisonColumnName(periodOf())]).toEqual(['Previous Period', 'Previous Period']);
        expect([comparisonLegend(year), comparisonColumnName(year)]).toEqual(['Previous Year', 'Previous Year']);
        expect([comparisonLegend(custom), comparisonColumnName(custom)]).toEqual(['1–14 Sep 2026', 'Comparison']);
        expect([comparisonLegend(null), comparisonColumnName(undefined)]).toEqual([undefined, undefined]);
    });

    it('captions the comparison by the shared lib\'s words', () => {
        expect(comparisonLine(periodOf())).toBe('vs prev 28 days');
        expect(comparisonLine(periodOf({ compare: { mode: 'year', align: 'weekday', start: '2025-10-07', end: '2025-11-03' } }))).toBe('vs same 28 days last year');
        expect(comparisonLine(periodOf({ compare: { mode: 'custom', align: 'weekday', start: '2026-09-01', end: '2026-09-14' } }))).toBe('vs 1–14 Sep 2026');
    });

    it('compares the last 91 days from 1 January with the 91 days before, not the year before', () => {
        const rolling = periodOf({ ...last91FromJanuary, query: { period: '91' } });
        const scope = scopeOn(rolling);

        expect(scope.rolling?.value).toBe(true);
        expect(comparisonLine(rolling)).toBe('vs prev 91 days');
        expect(compareName(rolling)).toBe('Previous Period');

        // The same days picked are Year to Date, whose period before is the year before.
        expect(compareName(periodOf({ ...last91FromJanuary, query: { period: '2026-01-01..2026-04-01' } }))).toBe('Previous Year');
    });

    it('gives the time the as-of day\'s figures reach, in Malaysia, only on that day', () => {
        expect(todayTimeOf('2026-11-02T03:42:00Z', '2026-11-02')).toBe('11:42am');
        expect(todayTimeOf('2026-11-01T17:00:00Z', '2026-11-02')).toBe('1:00am');
        expect(todayTimeOf('2026-11-01T15:00:00Z', '2026-11-02')).toBeNull();
        expect(todayTimeOf(null, '2026-11-02')).toBeNull();
    });

    it('gives the pills their words and the line under the dates', () => {
        const text = periodFilterText();

        expect(text.presets['last-91-days']).toBe('Last 91 Days');
        expect(text.modes).toEqual({ previous: 'Previous Period', year: 'Previous Year' });
        expect(text.clearPeriod).toBe('Clear the Period filter');
        expect(text.calendar.months).toHaveLength(12);
        expect(scopeOn(periodOf()).availableText.value).toBe('Data available: 1 Jan 2024 – 2 Nov 2026');
        expect(scopeOn(periodOf()).defaultPeriod.value).toEqual(range('2026-10-06', '2026-11-02'));
    });
});

describe('the period page to page', () => {
    beforeEach(() => {
        window.sessionStorage.clear();
        rememberedPeriod.value = null;
    });

    it('keeps the last period page\'s query for the tab', () => {
        rememberPeriod({ period: '91', compare: 'year' });

        expect(rememberedPeriod.value).toEqual({ period: '91', compare: 'year' });
        expect(JSON.parse(window.sessionStorage.getItem('cdp.period') ?? 'null')).toEqual({ period: '91', compare: 'year' });
    });

    it('is kept only by the tab\'s own page, not one in a frame (a slide-in, the export\'s capture)', () => {
        const parent = vi.spyOn(window, 'parent', 'get').mockReturnValue({} as Window);

        rememberPeriod({ period: '91' });
        parent.mockRestore();

        expect(rememberedPeriod.value).toBeNull();
        expect(window.sessionStorage.getItem('cdp.period')).toBeNull();
    });

    it('adds it to a link to a period page, not over a link\'s own period, keeping its other params', () => {
        const query = { period: '91', compare: 'year' };

        expect(withPeriod('/lifecycle', query)).toBe('/lifecycle?period=91&compare=year');
        expect(withPeriod('/', query)).toBe('/?period=91&compare=year');
        expect(withPeriod('/loyalty/performance/points-used', query)).toBe('/loyalty/performance/points-used?period=91&compare=year');
        expect(withPeriod('/vouchers?view=acquisition', query)).toBe('/vouchers?view=acquisition&period=91&compare=year');
        expect(withPeriod('/transactions?period=7', query)).toBe('/transactions?period=7');
        expect(withPeriod('/members', query)).toBe('/members');
        expect(withPeriod('/loyalty', query)).toBe('/loyalty');
    });

    it('leaves links alone with nothing kept, or the default kept', () => {
        expect(withPeriod('/lifecycle', null)).toBe('/lifecycle');
        expect(withPeriod('/lifecycle', {})).toBe('/lifecycle');
    });

    it('knows every page with a period: the menu\'s, the figure pages under them, a tier\'s, a Segment\'s and a Voucher\'s', () => {
        const pages = [
            '/',
            '/lifecycle',
            '/lifecycle/recency',
            '/lifecycle/acquisition-funnel',
            '/lifecycle/active-members',
            '/members/reachable',
            '/orders/contribution',
            '/orders/contribution/member-sales',
            '/orders/habits',
            '/orders/habits/member-orders',
            '/transactions',
            '/loyalty/analytics',
            '/loyalty/performance/points-used',
            '/loyalty/tiers/GOLD',
            '/rewards',
            '/referrals',
            '/referrals/all',
            '/referrals/performance/invites-sent',
            '/vouchers',
            '/vouchers/performance',
            '/vouchers/performance/vouchers-used',
            '/vouchers/12',
            '/campaigns/performance',
            '/campaigns/performance/total-cost',
            '/segments/6',
        ];
        const others = ['/members', '/members/imports', '/segments', '/segments/library', '/segments/create', '/segments/6/edit', '/vouchers/create', '/vouchers/settings', '/vouchers/12/edit', '/rewards/3', '/transactions/5', '/campaigns', '/campaigns/7', '/loyalty', '/loyalty/edit/points', '/referrals/rules', '/calendar'];

        expect(pages.filter((path) => !takesPeriod(path))).toEqual([]);
        expect(others.filter((path) => takesPeriod(path))).toEqual([]);
    });

    it('carries a page\'s own period on its links to a record\'s page, a list, and a figure page', () => {
        const query = { period: '2026-10-13..2026-10-23', compare: 'year', align: 'date' };
        const carried = 'period=2026-10-13..2026-10-23&compare=year&align=date';

        expect(withPeriod('/segments/6', query)).toBe(`/segments/6?${carried}`);
        expect(withPeriod('/segments/6?tab=members', query)).toBe(`/segments/6?tab=members&${carried}`);
        expect(withPeriod('/vouchers?type=amount', query)).toBe(`/vouchers?type=amount&${carried}`);
        expect(withPeriod('/loyalty/tiers/GOLD', query)).toBe(`/loyalty/tiers/GOLD?${carried}`);
        expect(withPeriod('/segments/create?rules=x', query)).toBe('/segments/create?rules=x');
    });

    it('opens a period page from a page without one on the period the tab last showed, as the side menu does', () => {
        const kept = { period: '2026-10-13..2026-10-23', compare: 'year', align: 'date' };

        expect(rememberedLink('/segments/6')).toBe('/segments/6');

        rememberPeriod(kept);

        expect(rememberedLink('/segments/6')).toBe('/segments/6?period=2026-10-13..2026-10-23&compare=year&align=date');
        expect(rememberedLink('/vouchers?type=amount')).toBe('/vouchers?type=amount&period=2026-10-13..2026-10-23&compare=year&align=date');
        expect(rememberedLink('/transactions?period=7')).toBe('/transactions?period=7');
        expect(rememberedLink('/campaigns/7')).toBe('/campaigns/7');
        expect(rememberedLink('/segments/6/edit')).toBe('/segments/6/edit');

        // The default kept: what the URL showed, nothing to add.
        rememberPeriod({});

        expect(rememberedLink('/segments/6')).toBe('/segments/6');
    });

    it('reads the period a page\'s URL names, leaving an older link\'s picks in `compare`', () => {
        expect(urlPeriodQuery('/vouchers/3?tab=terms&period=2026-10-13..2026-10-23&compare=year&align=date')).toEqual({ period: '2026-10-13..2026-10-23', compare: 'year', align: 'date' });
        expect(urlPeriodQuery('/vouchers/3?period=91&compare=4,5')).toEqual({ period: '91' });
        expect(urlPeriodQuery('/vouchers/3?tab=terms')).toEqual({});
    });
});
