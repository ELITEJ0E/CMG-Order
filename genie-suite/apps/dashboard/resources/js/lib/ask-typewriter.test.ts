import { describe, expect, it } from 'vitest';
import {
    commonPrefixLength,
    fastForwardTypewriter,
    nextTypewriterReveal,
} from '@/lib/ask-typewriter';

describe('commonPrefixLength', () => {
    it('returns the shared prefix length', () => {
        expect(commonPrefixLength('Sales are', 'Sales up')).toBe(6);
        expect(commonPrefixLength('', 'abc')).toBe(0);
        expect(commonPrefixLength('abc', 'abc')).toBe(3);
    });
});

describe('nextTypewriterReveal', () => {
    it('adds one letter at a time inside a word', () => {
        expect(nextTypewriterReveal('', 'Sales are')).toBe('S');
        expect(nextTypewriterReveal('S', 'Sales are')).toBe('Sa');
        expect(nextTypewriterReveal('Sale', 'Sales are')).toBe('Sales');
    });

    it('keeps the following space with the completed word', () => {
        expect(nextTypewriterReveal('Sales', 'Sales are ')).toBe('Sales ');
        expect(nextTypewriterReveal('Sales ', 'Sales are ')).toBe('Sales a');
    });

    it('continues when the target grows mid-animation', () => {
        expect(nextTypewriterReveal('Sales a', 'Sales are up 12%.')).toBe(
            'Sales ar',
        );
    });

    it('rewinds to the shared prefix when the target diverges', () => {
        expect(nextTypewriterReveal('Sales are', 'Sold')).toBe('S');
    });

    it('is a no-op when already caught up', () => {
        expect(nextTypewriterReveal('done', 'done')).toBe('done');
    });
});

describe('fastForwardTypewriter', () => {
    it('snaps to the full target', () => {
        expect(fastForwardTypewriter('Sales are up 12%.')).toBe(
            'Sales are up 12%.',
        );
    });
});
