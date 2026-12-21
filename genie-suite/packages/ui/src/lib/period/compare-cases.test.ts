import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { compareModes, compareRangeFor, defaultAlign, previousIsYear } from './compare-filter';
import type { CompareAlign, CompareMode } from './compare-filter';
import { parseIsoDate, toIsoDate } from './date-range';
import { formatPeriodToken } from './period-token';

/**
 * The cases `packages/genie-period` runs too (tests/FixtureTest.php), which owns them: the PHP gives the expected
 * values, so the picker and the figures cannot come to use different compare ranges.
 */
interface Cases {
    compare: {
        name: string;
        today: string;
        start: string;
        end: string;
        rolling?: boolean;
        mode: CompareMode;
        align: CompareAlign;
        compare: [string, string];
    }[];
    defaults: {
        name: string;
        today: string;
        start: string;
        end: string;
        rolling?: boolean;
        defaultAlign: CompareAlign;
        previousIsYear: boolean;
        modes: CompareMode[];
    }[];
    tokens: { start: string; end: string; token: string }[];
}

const cases: Cases = JSON.parse(
    readFileSync(
        new URL('../../../../genie-period/tests/fixtures/compare-cases.json', import.meta.url),
        'utf8',
    ),
);

function period(start: string, end: string) {
    return { start: parseIsoDate(start)!, end: parseIsoDate(end)! };
}

describe('the shared period cases', () => {
    it.each(cases.compare)('compares $name', (c) => {
        const range = period(c.start, c.end);
        const dates = compareRangeFor(c.mode, range, range, c.align, parseIsoDate(c.today)!, c.rolling ?? false);

        expect([toIsoDate(dates.start), toIsoDate(dates.end)]).toEqual(c.compare);
    });

    it.each(cases.defaults)('defaults $name', (c) => {
        const range = period(c.start, c.end);
        const today = parseIsoDate(c.today)!;
        const rolling = c.rolling ?? false;

        expect(defaultAlign(range, today, rolling)).toBe(c.defaultAlign);
        expect(previousIsYear(range, today, rolling)).toBe(c.previousIsYear);
        expect(compareModes(range, today, rolling)).toEqual(c.modes);
    });

    it.each(cases.tokens)('writes $token', (c) => {
        expect(formatPeriodToken(c.start, c.end)).toBe(c.token);
    });
});
