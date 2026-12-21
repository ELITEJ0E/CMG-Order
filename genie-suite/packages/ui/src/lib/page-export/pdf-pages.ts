/**
 * The A4 PDF's pages (HITL 2 b): the page export's capture cut into A4
 * pages, each cut in a gap where only the page's background shows, so a cut
 * never runs through a card or a line of text. Only a card taller than a
 * page is cut across, where the page runs out.
 */

/** A4 across (landscape), in points: a dashboard is laid out wide. */
export const A4_LANDSCAPE = { width: 841.89, height: 595.28 };
/** The white margin round each A4 page, in points (about 10 mm). */
export const A4_MARGIN = 28;

/** A band of the capture's rows, `start` up to but not including `end`. */
export type Band = [start: number, end: number];

/**
 * What a row of the capture holds: only the page's background (`blank`, a
 * gap between cards), no text or drawing but only a card's fill, edges and
 * lines (`quiet`, between a table's rows), or text and drawing (`ink`).
 */
export type RowKind = 'blank' | 'quiet' | 'ink';

/** The quiet rows in a row a cut across a tall card needs, not to touch text. */
export const QUIET_RUN = 4;

/**
 * How many of the capture's rows fill an A4 page's height, once the capture
 * is drawn across the page's width inside its margins.
 */
export function a4PageRows(captureWidth: number): number {
    const across = A4_LANDSCAPE.width - A4_MARGIN * 2;
    const down = A4_LANDSCAPE.height - A4_MARGIN * 2;

    return Math.floor((down / across) * captureWidth);
}

/**
 * Cut a capture `height` rows tall into bands of at most `pageRows` rows,
 * `kind(row)` telling what each row holds.
 *
 * A page ends in the last gap between cards that fits, when what follows
 * the gap fits on the next page. When it does not (a card taller than a
 * page), the gap would only leave the page part empty and the card cut
 * anyway, so the page is filled: it ends in the middle of the card's last
 * quiet stretch in the page's lower half (between a table's rows), or where
 * the page runs out when there is none. Blank rows at a page's top and at
 * the capture's end are left off.
 */
export function pageBands(
    height: number,
    pageRows: number,
    kind: (row: number) => RowKind,
): Band[] {
    if (height <= 0 || pageRows <= 0) {
        return [];
    }

    const blank = (row: number) => kind(row) === 'blank';
    let end = height;

    while (end > 0 && blank(end - 1)) {
        end--;
    }

    if (end === 0) {
        return [[0, Math.min(height, pageRows)]];
    }

    /** The first row at or after `row` that is not blank, or `end`. */
    const content = (row: number) => {
        while (row < end && blank(row)) {
            row++;
        }

        return row;
    };
    /** The last blank row in (`from`, `to`], or null. */
    const gap = (from: number, to: number) => {
        for (let row = Math.min(to, end - 1); row > from; row--) {
            if (blank(row)) {
                return row;
            }
        }

        return null;
    };
    /**
     * The middle of the last run of `QUIET_RUN` quiet rows in (`from`,
     * `to`], or null.
     */
    const quiet = (from: number, to: number) => {
        let run = 0;

        for (let row = to; row > from; row--) {
            if (kind(row) === 'quiet') {
                run++;
            } else if (run >= QUIET_RUN) {
                return row + 1 + Math.floor(run / 2);
            } else {
                run = 0;
            }
        }

        return run >= QUIET_RUN ? from + 1 + Math.floor(run / 2) : null;
    };

    const bands: Band[] = [];
    let start = 0;

    while (start < end) {
        const limit = start + pageRows;

        if (limit >= end) {
            bands.push([start, end]);
            break;
        }

        let cut = gap(start, limit);

        if (cut !== null) {
            const next = content(cut);
            const fitsNext =
                next + pageRows >= end || gap(next, next + pageRows) !== null;

            if (!fitsNext) {
                cut = null;
            }
        }

        cut ??= quiet(start + Math.floor(pageRows / 2), limit) ?? limit;
        bands.push([start, cut]);
        start = content(cut);
    }

    return bands;
}
