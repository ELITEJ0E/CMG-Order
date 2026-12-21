import { describe, expect, it } from 'vitest';
import {
    hasSalesTransactions,
    isKpiEmpty,
    kpiEmptyMessage,
    resolveKpiEmptyMessage,
} from '@/lib/kpi-empty-state';

describe('kpiEmptyMessage', () => {
    it('returns period-specific copy', () => {
        expect(kpiEmptyMessage('daily')).toBe(
            'No transactions recorded today.',
        );
        expect(kpiEmptyMessage('monthly')).toBe(
            'No transactions recorded this month.',
        );
        expect(kpiEmptyMessage('custom')).toBe(
            'No transactions recorded for this period.',
        );
    });
});

describe('hasSalesTransactions', () => {
    it('checks raw order counts', () => {
        expect(hasSalesTransactions(0)).toBe(false);
        expect(hasSalesTransactions(1)).toBe(true);
        expect(hasSalesTransactions(1234)).toBe(true);
    });
});

describe('isKpiEmpty', () => {
    const baseOptions = {
        period: 'daily' as const,
        orders: 0,
        activeMembersUnavailable: false,
    };

    it('marks sales KPIs empty when there are no orders', () => {
        expect(isKpiEmpty('total-sales', baseOptions)).toBe(true);
        expect(isKpiEmpty('gross-profit', baseOptions)).toBe(true);
        expect(isKpiEmpty('food-cost', baseOptions)).toBe(true);
        expect(isKpiEmpty('orders', baseOptions)).toBe(true);
    });

    it('always shows same-store growth even when there are no orders', () => {
        expect(isKpiEmpty('same-store-growth', baseOptions)).toBe(false);
    });

    it('marks active members empty when unavailable', () => {
        expect(
            isKpiEmpty('active-members', {
                ...baseOptions,
                orders: 12,
                activeMembersUnavailable: true,
            }),
        ).toBe(true);
    });

    it('returns period empty message for sales KPIs', () => {
        expect(resolveKpiEmptyMessage('total-sales', 'daily')).toBe(
            'No transactions recorded today.',
        );
    });
});
