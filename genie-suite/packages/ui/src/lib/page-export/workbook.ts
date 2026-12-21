/**
 * The page's Excel export (HITL 2 a, F9): one sheet per card, data points
 * only. A card's pieces (its figure, a chart's points, a table as shown)
 * each give a section, sent to the server, which writes the sheets
 * (WorkbookWriter).
 *
 * A figure stays a number in Excel and reads as the card prints it: its
 * number format comes from the text on the card ("RM 1,234", "81.6%",
 * "12:52", "RM 1.2k") and is checked against that text. A figure whose text
 * can't be matched is written as the text, so a cell never reads other than
 * the card does.
 */

/** One cell: a number with the format that prints it as shown, or text. */
export interface SheetCell {
    value: number | string | null;
    /** Excel's number format, for a number. */
    format?: string;
    bold?: boolean;
}

/** One piece of a card: a header row and its rows, under an optional title. */
export interface SheetSection {
    title?: string;
    columns: string[];
    rows: SheetCell[][];
}

/** One card's sheet. */
export interface CardSheet {
    title: string;
    sections: SheetSection[];
}

/** A line of the About sheet, the last, which says what was exported. */
export interface AboutLine {
    label: string;
    value: string;
}

const MAGNITUDES: Record<string, number> = { k: 1e3, K: 1e3, M: 1e6, B: 1e9 };

/** Text as a cell; empty text is an empty cell. */
export function textCell(text: string | null | undefined): SheetCell {
    return {
        value: text === null || text === undefined || text === '' ? null : text,
    };
}

function quoted(literal: string): string {
    return literal === '' ? '' : `"${literal.replace(/"/g, '""')}"`;
}

/**
 * A figure as a number printed as `text` shows it, or as `text` when the
 * two don't agree (a figure the card rounds to a word, or in another unit).
 * A missing figure is its text, such as "—". An arrow is a sign ("▼ 11.2%"
 * is -11.2, kept with its arrow), and a size printed alone where the figure
 * is below zero (a flat change, "0.5%") keeps the figure's sign.
 */
export function numberCell(
    value: number | null | undefined,
    text: string,
): SheetCell {
    const shown = text.trim();

    if (value === null || value === undefined || !Number.isFinite(value)) {
        return textCell(shown);
    }

    const duration = durationCell(value, shown);

    if (duration) {
        return duration;
    }

    const match =
        /^([^\d+\-−▲▼]*?)([+\-−▲▼]?)([^\d+\-−▲▼]*?)(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d+))?(.*)$/.exec(
            shown,
        );

    if (!match) {
        return textCell(shown);
    }

    const [, before, sign, between, integer, fraction = '', after] = match;
    const magnitude = /^([kKMB])(?![a-z])/.exec(after);
    const scale = magnitude ? MAGNITUDES[magnitude[1]] : 1;
    const suffix = magnitude ? after.slice(1) : after;
    const arrowed = sign === '▲' || sign === '▼';
    // Unsigned, the figure's own sign: the card printed its size.
    const negative =
        sign === '-' ||
        sign === '−' ||
        sign === '▼' ||
        (sign === '' && value < 0);
    const printed =
        (negative ? -1 : 1) *
        Number(`${integer.replace(/,/g, '')}.${fraction || '0'}`);
    // Within half the last printed digit: the same figure, rounded to print.
    const tolerance = (0.5 * 10 ** -fraction.length + 1e-9) * scale;

    if (Math.abs(value - printed * scale) > tolerance) {
        return textCell(shown);
    }

    const grouped = integer.includes(',') || integer.length <= 3;
    const digits =
        (grouped ? '#,##0' : '0') +
        (fraction ? `.${'0'.repeat(fraction.length)}` : '') +
        ','.repeat(Math.log10(scale) / 3);
    const unit = quoted(magnitude ? magnitude[1] + suffix : suffix);
    // Excel prints a negative section's figure without its sign: the
    // section places it where the card does, or, for a figure the card
    // printed positive, next to the digits, as the formatters do ("RM -5").
    const section = (signText: string) =>
        sign === ''
            ? `${quoted(before + between)}${quoted(signText)}${digits}${unit}`
            : `${quoted(before)}${quoted(signText)}${quoted(between)}${digits}${unit}`;
    const minus = arrowed ? '▼' : sign === '' || sign === '+' ? '-' : sign;
    const plus = arrowed ? '▲' : sign === '+' ? '+' : '';

    return { value, format: `${section(plus)};${section(minus)}` };
}

/** "12:52" or "1:02:03" (minutes or hours, then seconds) for a figure in seconds. */
function durationCell(seconds: number, text: string): SheetCell | null {
    const match = /^(\d+):(\d{2})(?::(\d{2}))?$/.exec(text);

    if (!match) {
        return null;
    }

    const [, first, second, third] = match;
    const total =
        third === undefined
            ? Number(first) * 60 + Number(second)
            : Number(first) * 3600 + Number(second) * 60 + Number(third);

    if (Math.abs(Math.round(seconds) - total) > 0) {
        return null;
    }

    // Excel's times are fractions of a day.
    return {
        value: seconds / 86_400,
        format: third === undefined ? '[m]:ss' : '[h]:mm:ss',
    };
}

/**
 * A change as the card prints it ("81.6%" with its arrow down) as a signed
 * number: -81.6, printed "-81.6%". Empty when there is none.
 */
export function changeCell(change: {
    value: string;
    direction: 'up' | 'down' | 'steady';
}): SheetCell {
    const text = change.value.trim();

    if (text === '') {
        return { value: null };
    }

    const unsigned = text.replace(/^[+\-−]\s*/, '');
    const negative = change.direction === 'down' || /^[-−]/.test(text);
    const signed = `${negative ? '-' : ''}${unsigned}`;
    const figure = /(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d+))?/.exec(unsigned);

    if (!figure) {
        return textCell(signed);
    }

    const magnitude = Number(figure[0].replace(/,/g, ''));

    return numberCell(negative ? -magnitude : magnitude, signed);
}

/**
 * A figure read from its printed text alone, for a card that holds only the text ("RM 1,234.50", "12.5%", "▼ 3.1%",
 * "1.2k"): the number it prints, printed as shown. Text that holds no single figure ("Outlet 12 of 30", "—", a date)
 * stays text. Only for a figure's cell: a name with a number in it would read as one.
 */
export function printedCell(text: string | null | undefined): SheetCell {
    const shown = (text ?? '').trim();
    const match = /^[^\d+\-−▲▼]*?([+\-−▲▼]?)[^\d+\-−▲▼]*?(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d+))?([^\d]*)$/.exec(shown);

    if (!match) {
        return textCell(shown);
    }

    const [, sign, integer, fraction = '', after] = match;
    const magnitude = /^([kKMB])(?![a-z])/.exec(after);
    const negative = sign === '-' || sign === '−' || sign === '▼';
    const value = (negative ? -1 : 1) * Number(`${integer.replace(/,/g, '')}.${fraction || '0'}`) * (magnitude ? MAGNITUDES[magnitude[1]] : 1);

    return numberCell(value, shown);
}
