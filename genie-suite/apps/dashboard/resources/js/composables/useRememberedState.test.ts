import { describe, expect, it } from 'vitest';
import { isReactive, nextTick } from 'vue';
import { useRememberedState } from '@/composables/useRememberedState';

describe('useRememberedState', () => {
    it('hands back the state itself, not a Ref around it', async () => {
        const state = useRememberedState(
            { tab: 'sales', columns: ['orders', 'netSales'] },
            'useRememberedState.test',
        );

        expect(isReactive(state)).toBe(true);
        expect(state.columns).toEqual(['orders', 'netSales']);

        state.columns.push('change');
        await nextTick();

        expect(state.columns).toContain('change');
    });
});
