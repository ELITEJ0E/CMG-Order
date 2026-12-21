import { describe, expect, it } from 'vitest';
import { picksUrl } from '@/components/measure/compareWith';

describe('Compare with\'s picks in the URL', () => {
    it('go in `with`, keeping the period\'s own `compare` and the rest', () => {
        expect(picksUrl([5, 8], 'http://cdp.test/vouchers/performance/vouchers-used?period=91&compare=year')).toBe(
            '/vouchers/performance/vouchers-used?period=91&compare=year&with=5%2C8',
        );
        expect(picksUrl(['c5'], 'http://cdp.test/campaigns/performance/attributable-sales?compare=2026-09&with=a8')).toBe(
            '/campaigns/performance/attributable-sales?compare=2026-09&with=c5',
        );
    });

    it('take the place of an older link\'s picks in `compare`', () => {
        expect(picksUrl([8], 'http://cdp.test/vouchers/5?compare=8,9&tab=performance')).toBe('/vouchers/5?tab=performance&with=8');
    });

    it('leave the URL when none is picked', () => {
        expect(picksUrl([], 'http://cdp.test/vouchers/5?period=7&with=8')).toBe('/vouchers/5?period=7');
        expect(picksUrl([], 'http://cdp.test/vouchers/5?compare=8')).toBe('/vouchers/5');
    });
});
