import { describe, expect, it } from 'vitest';
import { briefTimeText } from '@/lib/brief-quote';

describe('briefTimeText', () => {
    const now = new Date(2026, 10, 18, 15, 0);

    it('shows the time alone for a brief written today', () => {
        expect(briefTimeText(new Date(2026, 10, 18, 11, 42), now)).toBe(
            '11:42am',
        );
    });

    it('shows the day too for a brief written earlier', () => {
        expect(briefTimeText(new Date(2026, 10, 17, 7, 30), now)).toBe(
            '17 Nov 2026, 7:30am',
        );
    });
});
