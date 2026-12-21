import { describe, expect, it } from 'vitest';
import { previewTarget, withPreview } from '@/lib/detail-preview';

describe('withPreview', () => {
    it('names the slide-in after the page’s own query', () => {
        expect(
            withPreview('/outlets?period=2026-07', {
                kind: 'outlet',
                key: '140078',
            }),
        ).toBe('/outlets?period=2026-07&preview=outlet%3A140078');
        expect(withPreview('/menu', { kind: 'item', key: 'DRK 2' })).toBe(
            '/menu?preview=item%3ADRK%202',
        );
    });

    it('replaces an open slide-in rather than adding a second', () => {
        expect(
            withPreview('/outlets?preview=outlet%3A1&outlets=1,2', {
                kind: 'outlet',
                key: '2',
            }),
        ).toBe('/outlets?outlets=1,2&preview=outlet%3A2');
    });

    it('closes the slide-in and keeps the rest', () => {
        expect(
            withPreview('/outlets?preview=outlet%3A1&period=2026-07', null),
        ).toBe('/outlets?period=2026-07');
        expect(withPreview('/outlets?preview=outlet%3A1', null)).toBe(
            '/outlets',
        );
    });
});

describe('previewTarget', () => {
    it('reads the slide-in a URL names', () => {
        expect(previewTarget('/outlets?preview=outlet%3A140078')).toEqual({
            kind: 'outlet',
            key: '140078',
        });
        expect(
            previewTarget('/menu?period=2026-07&preview=item:DRK-002'),
        ).toEqual({
            kind: 'item',
            key: 'DRK-002',
        });
    });

    it('is null for none, an unknown kind or no key', () => {
        expect(previewTarget('/outlets')).toBeNull();
        expect(previewTarget('/outlets?preview=region%3ACentral')).toBeNull();
        expect(previewTarget('/outlets?preview=outlet%3A')).toBeNull();
    });
});
