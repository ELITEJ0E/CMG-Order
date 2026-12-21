import { describe, expect, it } from 'vitest';
import { ORDER_FILTERS, readFilters, writeFilter } from '@/transactions';

describe("All Orders' filters in the URL", () => {
    it('reads each kind back as its column menu shows it', () => {
        expect(
            readFilters(ORDER_FILTERS, {
                order: 'HH1-0042',
                status: 'completed,refunded',
                member: 'member:CUS-01',
                net: '1..1000',
                total: '..50',
                date: '2026-01-01..',
            }),
        ).toEqual({
            order: { contains: 'HH1-0042' },
            status: { oneOf: ['completed', 'refunded'] },
            member: { oneOf: ['member'], contains: 'CUS-01' },
            net: { from: '1', to: '1000' },
            total: { to: '50' },
            date: { from: '2026-01-01' },
        });
    });

    it('leaves out a key the list does not filter by', () => {
        expect(readFilters(ORDER_FILTERS, { time: '10:00', net: '5..' })).toEqual({ net: { from: '5' } });
    });

    it('writes a range back as it reads it', () => {
        const written = writeFilter(ORDER_FILTERS, 'net', { from: '1', to: '1000' });

        expect(written).toBe('1..1000');
        expect(readFilters(ORDER_FILTERS, { net: written }).net).toEqual({ from: '1', to: '1000' });
    });
});
