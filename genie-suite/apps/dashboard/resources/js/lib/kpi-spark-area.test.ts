import { describe, expect, it } from 'vitest';
import { sparkArea } from '@/lib/kpi-spark-area';

describe('sparkArea', () => {
    it('spreads a day-by-day series across the box, the highest value on top', () => {
        expect(sparkArea([1, 3, 2])).toEqual({
            line: '0,42 120,10 240,26',
            area: '0,52 0,42 120,10 240,26 240,52',
        });
    });

    it('leaves room for the rest of a month', () => {
        expect(sparkArea({ 1: 5, 2: 5 }, [1, 3])?.line).toBe('0,26 120,26');
    });

    it('draws nothing from one value, and skips gaps', () => {
        expect(sparkArea([4])).toBeNull();
        expect(sparkArea([1, null, 3])?.line).toBe('0,42 240,10');
    });
});
