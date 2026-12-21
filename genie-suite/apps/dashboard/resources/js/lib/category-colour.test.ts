import { describe, expect, it } from 'vitest';
import { categoryColours } from './category-colour';

describe('categoryColours', () => {
    it('deals the palette out in alphabetical order', () => {
        const colours = categoryColours([
            'Tea',
            'Burgers',
            'Coffee',
            'Burgers',
        ]);

        expect([...colours]).toEqual([
            ['Burgers', 'var(--menu-cat-1)'],
            ['Coffee', 'var(--menu-cat-2)'],
            ['Tea', 'var(--menu-cat-3)'],
        ]);
    });

    it('gives fifteen categories fifteen colours, then starts again', () => {
        const names = Array.from(
            { length: 16 },
            (_, i) => `Category ${String(i).padStart(2, '0')}`,
        );
        const colours = categoryColours(names);

        expect(new Set([...colours.values()].slice(0, 15)).size).toBe(15);
        expect(colours.get('Category 15')).toBe('var(--menu-cat-1)');
    });
});
