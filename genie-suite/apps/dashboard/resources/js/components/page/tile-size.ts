/**
 * A card's size in the one card grid (TileGrid), in columns of four and rows
 * of one KPI card (`--dg-row`). The prototype's names are in brackets.
 *
 * - `kpi` (s1): a KPI card, 1 column × 1 row.
 * - `band` (s4): Today's Brief or Live Updates, 2 columns × 1 row.
 * - `panel` (s2): a chart or a table, 2 columns × 2 rows.
 * - `wide`: a chart across the page, 4 columns × 2 rows.
 * - `stat`: a figure with no trend behind it, 1 column, its own height.
 * - `full`: across the page at its own height: figure tabs, long tables.
 *
 * At 940px and under a `band` or `panel` takes the full width and a `kpi`
 * stays a quarter; at 640px and under a `kpi` takes half (HITL 5).
 */
export type TileSize = 'kpi' | 'band' | 'panel' | 'wide' | 'stat' | 'full';

/** The body of a card grid tile of a set height, whose content must fit it. */
const SET_HEIGHT_BODY = (['band', 'panel', 'wide'] satisfies TileSize[])
    .map((size) => `.tile[data-tile-size="${size}"] [data-panel-body]`)
    .join(', ');

/**
 * The body of the set-height tile `element` sits in, or null on a page or in
 * a tile of its own height. What a card holds past the body's foot waits for
 * its Show All, which marks the card `data-shown-all` to grow the tile to it
 * (HITL 42, F7): a tile never scrolls inside.
 */
export function setHeightTileBody(
    element: Element | null | undefined,
): HTMLElement | null {
    return element?.closest<HTMLElement>(SET_HEIGHT_BODY) ?? null;
}
