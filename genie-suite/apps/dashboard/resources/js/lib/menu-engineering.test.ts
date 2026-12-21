import { describe, expect, it } from 'vitest';
import { quadrantName, splitScale } from './menu-engineering';

describe('splitScale', () => {
    it('puts the threshold in the middle and the ends at the edges', () => {
        expect(splitScale(2, 2, 0, 10)).toBe(0.5);
        expect(splitScale(0, 2, 0, 10)).toBe(0);
        expect(splitScale(10, 2, 0, 10)).toBe(1);
    });

    it('scales each side on its own', () => {
        expect(splitScale(1, 2, 0, 10)).toBe(0.25);
        expect(splitScale(6, 2, 0, 10)).toBe(0.75);
    });

    it('keeps a side with no spread at the middle', () => {
        expect(splitScale(3, 3, 3, 3)).toBe(0.5);
    });
});

describe('quadrantName', () => {
    it('names one item in the singular', () => {
        expect(quadrantName('star')).toBe('Star');
        expect(quadrantName('plowhorse')).toBe('Plowhorse');
        expect(quadrantName('dog')).toBe('Dog');
    });
});
