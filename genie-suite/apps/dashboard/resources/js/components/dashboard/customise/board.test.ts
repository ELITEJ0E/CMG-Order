import { describe, expect, it } from 'vitest';
import type { CardDefinitionData, CardId } from '@/types/generated/Cards';
import { cellsOf, moveTo, pack, rowsOf, sketchOf, spanOf } from './board';

function card(over: Partial<CardDefinitionData>): CardDefinitionData {
    return {
        id: 'sales.net-sales',
        kind: 'kpi',
        title: 'Net Sales',
        tooltip: null,
        area: 'sales',
        wide: false,
        rows: 1,
        filters: ['period'],
        coverage: 'last-sync',
        available: true,
        ...over,
    } as CardDefinitionData;
}

describe('spanOf', () => {
    it('follows the card grid at 1440: a KPI card a column, a band or panel half, a wide card all four', () => {
        expect(spanOf('kpi', 1134)).toEqual({ cols: 1, rows: 1 });
        expect(spanOf('band', 1134)).toEqual({ cols: 2, rows: 1 });
        expect(spanOf('panel', 1134)).toEqual({ cols: 2, rows: 2 });
        expect(spanOf('wide', 1134)).toEqual({ cols: 4, rows: 2 });
    });

    it('takes a band or panel full width at 940 and under, and a KPI card half at 640 and under', () => {
        expect(spanOf('band', 940)).toEqual({ cols: 4, rows: 1 });
        expect(spanOf('panel', 941)).toEqual({ cols: 2, rows: 2 });
        expect(spanOf('kpi', 641)).toEqual({ cols: 1, rows: 1 });
        expect(spanOf('kpi', 358)).toEqual({ cols: 2, rows: 1 });
    });
});

describe('pack', () => {
    it('places the standard board in four rows of four', () => {
        const spans = [
            { cols: 2, rows: 1 },
            { cols: 2, rows: 1 },
            ...Array(4).fill({ cols: 1, rows: 1 }),
            { cols: 2, rows: 2 },
            { cols: 2, rows: 2 },
        ];
        const placed = pack(spans);

        expect(placed.map((p) => [p.col, p.row])).toEqual([
            [0, 0],
            [2, 0],
            [0, 1],
            [1, 1],
            [2, 1],
            [3, 1],
            [0, 2],
            [2, 2],
        ]);
        expect(rowsOf(placed)).toBe(4);
    });

    it('fills a gap a wider card left, as row dense does', () => {
        // A panel, a wide card that can't fit beside it, then a KPI card
        // that goes back up into the gap beside the panel.
        const placed = pack([
            { cols: 2, rows: 2 },
            { cols: 4, rows: 2 },
            { cols: 1, rows: 1 },
        ]);

        expect(placed.map((p) => [p.col, p.row])).toEqual([
            [0, 0],
            [0, 2],
            [2, 0],
        ]);
        expect(rowsOf(placed)).toBe(4);
    });

    it('is empty for an empty board', () => {
        expect(pack([])).toEqual([]);
        expect(rowsOf([])).toBe(0);
    });
});

describe('moveTo', () => {
    const board = ['a', 'b', 'c', 'd'] as unknown as CardId[];

    it('moves a card to an index, the others keeping their order', () => {
        expect(moveTo(board, 'd' as CardId, 0)).toEqual(['d', 'a', 'b', 'c']);
        expect(moveTo(board, 'a' as CardId, 2)).toEqual(['b', 'c', 'a', 'd']);
    });

    it('clamps the index to the board', () => {
        expect(moveTo(board, 'b' as CardId, 99)).toEqual(['a', 'c', 'd', 'b']);
        expect(moveTo(board, 'c' as CardId, -1)).toEqual(['c', 'a', 'b', 'd']);
    });
});

describe('cellsOf', () => {
    it('counts as the server does: KPI 1, Today 2, a chart or table 2 or 4 a row', () => {
        expect(cellsOf(card({ kind: 'kpi' }))).toBe(1);
        expect(cellsOf(card({ kind: 'today' }))).toBe(2);
        expect(cellsOf(card({ kind: 'chart', rows: 2 }))).toBe(4);
        expect(cellsOf(card({ kind: 'chart', rows: 1 }))).toBe(2);
        expect(cellsOf(card({ kind: 'table', rows: 2, wide: true }))).toBe(8);
    });
});

describe('sketchOf', () => {
    it('draws what the card draws', () => {
        expect(sketchOf(card({ id: 'today.brief', kind: 'today' }))).toBe(
            'brief',
        );
        expect(sketchOf(card({ id: 'outlets.ranking', kind: 'chart' }))).toBe(
            'rank',
        );
        expect(sketchOf(card({}))).toBe('kpi');
        expect(sketchOf(card({ id: 'sales.channel-mix', kind: 'chart' }))).toBe(
            'bars',
        );
        expect(
            sketchOf(
                card({ id: 'sales.channels.share-over-time', kind: 'chart' }),
            ),
        ).toBe('cols');
        expect(
            sketchOf(card({ id: 'sales.net-sales.trend', kind: 'chart' })),
        ).toBe('trend');
        expect(
            sketchOf(card({ id: 'sales.channels.by-outlet', kind: 'table' })),
        ).toBe('table');
    });
});
