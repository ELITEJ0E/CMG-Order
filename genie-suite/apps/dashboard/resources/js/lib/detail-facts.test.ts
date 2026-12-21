import { describe, expect, it, vi } from 'vitest';
import { soldThrough, tenure, tenureText } from '@/lib/detail-facts';
import type { MixRowData } from '@/types/generated/Sales';

vi.mock('@/i18n', () => ({
    __: (text: string, params: Record<string, unknown> = {}) =>
        text.replace(/:(\w+)/g, (match, key) => String(params[key] ?? match)),
}));

describe('tenure', () => {
    const today = new Date(2026, 7, 10);

    it('counts whole months, not a month begun', () => {
        expect(tenure('2020-01-05', today)).toEqual({ years: 6, months: 7 });
        expect(tenure('2026-07-11', today)).toEqual({ years: 0, months: 0 });
        expect(tenure('2026-07-10', today)).toEqual({ years: 0, months: 1 });
    });

    it('is null without a date or for one still to come', () => {
        expect(tenure(null, today)).toBeNull();
        expect(tenure('2026-09-01', today)).toBeNull();
    });
});

describe('tenureText', () => {
    it('says years and months, singular or plural', () => {
        expect(tenureText({ years: 6, months: 7 })).toBe('6 yrs 7 mos');
        expect(tenureText({ years: 1, months: 1 })).toBe('1 yr 1 mo');
        expect(tenureText({ years: 0, months: 3 })).toBe('3 mos');
        expect(tenureText({ years: 2, months: 0 })).toBe('2 yrs');
        expect(tenureText({ years: 0, months: 0 })).toBe('Under a month');
    });
});

describe('soldThrough', () => {
    it('keeps the channels with sales, in the mix order', () => {
        const row = (label: string, netSales: number) =>
            ({ label, netSales }) as MixRowData;

        expect(
            soldThrough([
                row('POS', 600),
                row('GrabFood', 400),
                row('Kiosk', 0),
            ]),
        ).toEqual(['POS', 'GrabFood']);
        expect(soldThrough(undefined)).toEqual([]);
    });
});
