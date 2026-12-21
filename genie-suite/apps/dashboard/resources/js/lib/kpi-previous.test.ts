import { describe, expect, it } from 'vitest';
import { formatPreviousValue } from '@/lib/kpi-previous';

describe('formatPreviousValue', () => {
    it("matches the current value's RM prefix and decimals", () => {
        expect(formatPreviousValue('RM 182,475', 170857)).toBe('RM 170,857');
    });

    it('matches a percent suffix and its decimal precision', () => {
        expect(formatPreviousValue('40.0%', 35.5)).toBe('35.5%');
    });

    it('formats mm:ss headlines from raw previous seconds', () => {
        expect(formatPreviousValue('12:00', 600)).toBe('10:00');
        expect(formatPreviousValue('1:05', 125)).toBe('2:05');
    });

    it('returns undefined when there is no previous value', () => {
        expect(formatPreviousValue('RM 100', null)).toBeUndefined();
        expect(formatPreviousValue('RM 100', undefined)).toBeUndefined();
    });
});
