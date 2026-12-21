import { describe, expect, it, vi } from 'vitest';
import { memberNote, operationsNote, rewardNote } from '@/lib/kpi-notes';
import type { MetricData } from '@/types/generated/Shared';

vi.mock('@inertiajs/vue3', () => ({ usePage: () => ({ props: {} }) }));

function metric(fields: Partial<MetricData> = {}): MetricData {
    return { value: 1, context: null, ...fields } as MetricData;
}

describe('operationsNote', () => {
    it('names the slowest outlet for a time', () => {
        expect(operationsNote('prepTime', metric({ context: 'Bangsar' }))).toBe(
            'Slowest: Bangsar',
        );
    });

    it('names the lowest outlet when higher is better, else the highest', () => {
        expect(
            operationsNote('fulfillmentRate', metric({ context: 'Bangsar' })),
        ).toBe('Lowest: Bangsar');
        expect(
            operationsNote('refundRate', metric({ context: 'Bangsar' })),
        ).toBe('Highest: Bangsar');
    });

    it('has none without an outlet', () => {
        expect(operationsNote('prepTime', metric())).toBeUndefined();
        expect(operationsNote('prepTime', undefined)).toBeUndefined();
    });
});

describe('memberNote', () => {
    it("words Active Members' share of all members", () => {
        expect(memberNote('activeMembers', { activeSharePct: 40 })).toBe(
            '40.0% of members',
        );
    });

    it('has none for other measures, or without the share', () => {
        expect(
            memberNote('newMembers', { activeSharePct: 40 }),
        ).toBeUndefined();
        expect(
            memberNote('activeMembers', { activeSharePct: null }),
        ).toBeUndefined();
        expect(memberNote('activeMembers', null)).toBeUndefined();
    });
});

describe('rewardNote', () => {
    it('words Reward Cost as a share of member sales when it has a value', () => {
        expect(rewardNote('rewardCost', metric(), null)).toBe(
            'of member sales',
        );
        expect(
            rewardNote('rewardCost', metric({ value: null }), null),
        ).toBeUndefined();
    });

    it("words Points Outstanding's points", () => {
        expect(
            rewardNote('pointsOutstanding', metric(), {
                pointsOutstanding: 12500,
            }),
        ).toBe('12.5k points');
        expect(
            rewardNote('pointsOutstanding', metric(), {
                pointsOutstanding: null,
            }),
        ).toBeUndefined();
    });
});
