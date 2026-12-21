import { describe, expect, it } from 'vitest';
import {
    placeOf,
    previousPlace,
    stepTrail,
    TRAIL_LENGTH,
} from '@/lib/back-trail';

describe('placeOf', () => {
    it('keeps the path and its own query, not the filters or the slide-in', () => {
        expect(
            placeOf('/outlet?id=140078&period=2026-07&preview=item%3ABUR-001'),
        ).toBe('/outlet?id=140078');
        expect(placeOf('/sales/net-sales?period=2026-07&outlets=1,2')).toBe(
            '/sales/net-sales',
        );
    });
});

describe('stepTrail', () => {
    it('puts a new page on top and leaves a filter change alone', () => {
        const trail = stepTrail(stepTrail([], '/'), '/sales/net-sales');

        expect(trail).toEqual(['/', '/sales/net-sales']);
        expect(stepTrail(trail, '/sales/net-sales?period=2026-07')).toBe(trail);
        expect(previousPlace(trail)).toBe('/');
    });

    it('steps back when the visit is to the page before', () => {
        expect(
            stepTrail(
                ['/', '/sales', '/sales/net-sales'],
                '/sales?period=2026-07',
            ),
        ).toEqual(['/', '/sales']);
    });

    it('keeps only the latest pages', () => {
        const long = Array.from({ length: TRAIL_LENGTH }, (_, i) => `/p${i}`);

        expect(stepTrail(long, '/next')).toEqual([...long.slice(1), '/next']);
    });
});
