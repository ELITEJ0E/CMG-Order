import { describe, expect, it } from 'vitest';
import {
    A4_LANDSCAPE,
    A4_MARGIN,
    a4PageRows,
    pageBands,
    QUIET_RUN,
} from './pdf-pages';
import type { RowKind } from './pdf-pages';

/** A capture whose rows are blank except in the given [start, end) blocks. */
function capture(...blocks: [number, number][]) {
    return (row: number): RowKind =>
        blocks.some(([start, end]) => row >= start && row < end)
            ? 'ink'
            : 'blank';
}

/** A tall table, 0 to `height`: rows of text `pitch` apart, quiet between. */
function table(height: number, pitch: number, text: number) {
    return (row: number): RowKind =>
        row >= height ? 'blank' : row % pitch < text ? 'ink' : 'quiet';
}

describe('pageBands', () => {
    it('keeps a capture that fits on one page whole, without its blank end', () => {
        expect(pageBands(500, 800, capture([0, 120], [140, 420]))).toEqual([
            [0, 420],
        ]);
    });

    it('cuts in the last gap that fits, never through a card', () => {
        // Cards at 0-300, 316-700 and 716-1100; a page holds 800 rows.
        const blank = capture([0, 300], [316, 700], [716, 1100]);

        expect(pageBands(1100, 800, blank)).toEqual([
            [0, 715],
            [716, 1100],
        ]);
    });

    it('starts each page on its content, not on the gap', () => {
        const blank = capture([0, 300], [340, 900]);

        expect(pageBands(900, 600, blank)).toEqual([
            [0, 339],
            [340, 900],
        ]);
    });

    it('fills the page when the card after the gap is taller than a page', () => {
        // A 900-row table after a short header: cutting at the header's gap
        // would leave the first page nearly empty and still cut the table.
        const blank = capture([0, 100], [120, 1020]);

        expect(pageBands(1020, 600, blank)).toEqual([
            [0, 600],
            [600, 1020],
        ]);
    });

    it('cuts a card taller than a page where the page runs out', () => {
        expect(pageBands(1500, 600, capture([0, 1500]))).toEqual([
            [0, 600],
            [600, 1200],
            [1200, 1500],
        ]);
    });

    it('cuts a tall table between its rows, never through their text', () => {
        // Rows of text 40 apart, the text the first 14 of each.
        const bands = pageBands(1500, 600, table(1500, 40, 14));

        // The middle of the quiet stretch above the page's end.
        expect(bands[0]).toEqual([0, 587]);
        expect(bands.at(-1)?.[1]).toBe(1500);

        for (const [start, end] of bands) {
            expect(end - start).toBeLessThanOrEqual(600);
        }

        for (const [, end] of bands.slice(0, -1)) {
            expect(end % 40).toBeGreaterThanOrEqual(14);
        }
    });

    it('cuts where the page runs out when the card has no quiet stretch', () => {
        // Quiet runs shorter than a cut needs.
        const pitch = QUIET_RUN + 2;

        expect(pageBands(1500, 600, table(1500, pitch, 3))[0]).toEqual([
            0, 600,
        ]);
    });

    it('gives a blank capture one page', () => {
        expect(pageBands(300, 600, () => 'blank')).toEqual([[0, 300]]);
        expect(pageBands(0, 600, () => 'blank')).toEqual([]);
    });

    it('never makes a band taller than a page', () => {
        const blank = capture(
            [0, 236],
            [252, 740],
            [756, 1240],
            [1256, 2600],
            [2616, 2700],
        );
        const bands = pageBands(2800, 811, blank);

        for (const [start, end] of bands) {
            expect(end - start).toBeLessThanOrEqual(811);
            expect(end).toBeGreaterThan(start);
        }

        expect(bands[0][0]).toBe(0);
        expect(bands.at(-1)?.[1]).toBe(2700);
    });
});

describe('a4PageRows', () => {
    it("is the page's height inside its margins, in the capture's rows", () => {
        const across = A4_LANDSCAPE.width - A4_MARGIN * 2;
        const down = A4_LANDSCAPE.height - A4_MARGIN * 2;

        expect(a4PageRows(1184)).toBe(Math.floor((1184 * down) / across));
        expect(a4PageRows(2368)).toBeGreaterThanOrEqual(2 * a4PageRows(1184));
    });
});
