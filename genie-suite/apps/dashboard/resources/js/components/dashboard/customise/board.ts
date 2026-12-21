import type { TileSize } from '@/components/page/tile-size';
import type {
    CardDefinitionData,
    CardId,
    CardKind,
} from '@/types/generated/Cards';

/**
 * Customise's board (card-registry.md, Frontend; HITL 47 a): the layout as
 * blocks placed as the card grid places its cards. The grid flows `row
 * dense` (TileGrid), so the order of the cards is the whole layout and
 * `pack()` gives every block its cell from the order alone.
 */

/** The card grid's columns (`.tile-grid`). */
export const COLUMNS = 4;

/** A block's span on the grid, in columns and rows. */
export interface Span {
    cols: number;
    rows: number;
}

/** Where `pack()` puts a block: its first column and row, and its span. */
export interface Placement extends Span {
    col: number;
    row: number;
}

/**
 * A tile's span in a grid this wide, as `.tile-grid`'s container queries
 * draw it (HITL 5): at 940px and under a band or panel takes the full width;
 * at 640px and under a KPI card takes half.
 */
export function spanOf(size: TileSize, gridWidth: number): Span {
    switch (size) {
        case 'kpi':
        case 'stat':
            return { cols: gridWidth <= 640 ? 2 : 1, rows: 1 };
        case 'band':
            return { cols: gridWidth <= 940 ? COLUMNS : 2, rows: 1 };
        case 'panel':
            return { cols: gridWidth <= 940 ? COLUMNS : 2, rows: 2 };
        default:
            return { cols: COLUMNS, rows: 2 };
    }
}

/**
 * Places blocks in order as `grid-auto-flow: row dense` does: each in the
 * first free cell, from the top left, where its span fits, so a later small
 * card fills a gap an earlier wide one left.
 */
export function pack(spans: Span[], columns = COLUMNS): Placement[] {
    const taken: boolean[][] = [];
    const free = (row: number, col: number) => !taken[row]?.[col];

    return spans.map(({ cols: wanted, rows }) => {
        const cols = Math.min(wanted, columns);

        for (let row = 0; ; row++) {
            for (let col = 0; col + cols <= columns; col++) {
                let fits = true;

                for (let r = row; r < row + rows && fits; r++) {
                    for (let c = col; c < col + cols && fits; c++) {
                        fits = free(r, c);
                    }
                }

                if (fits) {
                    for (let r = row; r < row + rows; r++) {
                        taken[r] ??= [];

                        for (let c = col; c < col + cols; c++) {
                            taken[r][c] = true;
                        }
                    }

                    return { col, row, cols, rows };
                }
            }
        }
    });
}

/** The rows the packed blocks take. */
export function rowsOf(placements: Placement[]): number {
    return Math.max(0, ...placements.map((p) => p.row + p.rows));
}

/** The list with `id` moved to `index` (clamped), the others in order. */
export function moveTo(board: CardId[], id: CardId, index: number): CardId[] {
    const rest = board.filter((card) => card !== id);
    const at = Math.max(0, Math.min(index, rest.length));

    return [...rest.slice(0, at), id, ...rest.slice(at)];
}

/**
 * The grid cells a card takes, which the 48-cell limit counts (HITL 51 a),
 * as `CardDefinitionData::cells()` counts them on the server.
 */
export function cellsOf(card: CardDefinitionData): number {
    switch (card.kind) {
        case 'kpi':
            return 1;
        case 'today':
            return 2;
        default:
            return (card.wide ? 4 : 2) * card.rows;
    }
}

/** A block's second line: the library's tab for its kind. */
export const KIND_LABELS: Record<CardKind, string> = {
    today: 'Today',
    kpi: 'KPI Card',
    chart: 'Chart',
    table: 'Table',
};

/** The grey sketch a block draws, by what its card draws. */
export type Sketch =
    | 'brief'
    | 'live'
    | 'kpi'
    | 'trend'
    | 'bars'
    | 'cols'
    | 'rank'
    | 'table'
    | 'tabtable';

/**
 * The sketch for a card: enough to tell a KPI card from a trend, a bar list
 * or a table at a glance (the prototype's placeholder sketches). It is not
 * the card's figures.
 */
export function sketchOf(card: CardDefinitionData): Sketch {
    switch (card.id) {
        case 'today.brief':
            return 'brief';
        case 'today.live-updates':
            return 'live';
        case 'outlets.ranking':
            return 'rank';
        case 'menu.movers':
            return 'tabtable';
    }

    if (card.kind === 'kpi') {
        return 'kpi';
    }

    if (card.kind === 'table') {
        return 'table';
    }

    if (card.id.endsWith('-mix')) {
        return 'bars';
    }

    return card.id.endsWith('.share-over-time') ? 'cols' : 'trend';
}
