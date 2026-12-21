import { describe, expect, it } from 'vitest';
import { formatPeriodToken } from './period-token';

describe('formatPeriodToken', () => {
    it('writes a day, a whole month, or a range', () => {
        expect(formatPeriodToken('2026-07-14', '2026-07-14')).toBe('2026-07-14');
        expect(formatPeriodToken('2026-07-01', '2026-07-31')).toBe('2026-07');
        expect(formatPeriodToken('2028-02-01', '2028-02-29')).toBe('2028-02');
        expect(formatPeriodToken('2026-07-01', '2026-07-30')).toBe('2026-07-01..2026-07-30');
        expect(formatPeriodToken('2026-07-13', '2026-07-19')).toBe('2026-07-13..2026-07-19');
    });
});
