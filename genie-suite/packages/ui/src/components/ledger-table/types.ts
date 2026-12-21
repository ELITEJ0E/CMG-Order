import type { SheetCell } from '../../lib/page-export/workbook';
import type { DateFieldText } from '../date-field';

/**
 * A ledger table: a long list read in the database a page at a time, as the midfi's All Transactions and All Members
 * show it. A filter and sort on each column, chips for the filters in force, Edit Columns and a pager. The table owns
 * none of the data: the page reads its rows, and turns the filters, sort and page into its URL.
 */

/** One choice of a tick-list filter. */
export interface LedgerOption {
    value: string;
    label: string;
}

/** How a column filters. Every label is the caller's, already translated. */
export type LedgerFilterSpec =
    /** Text the cell contains. */
    | { kind: 'contains'; placeholder?: string }
    /** Any of the ticked values, optionally narrowed by text the cell contains (e.g. part of an ID). */
    | { kind: 'oneOf'; options: LedgerOption[]; contains?: { label: string; placeholder?: string } }
    /** A from–to range of numbers, either end open; `prefix` marks money (e.g. "RM"). */
    | { kind: 'range'; prefix?: string; decimals?: boolean }
    /** A from–to range of days, either end open. */
    | { kind: 'dates' };

/** A filter in force. A range or dates have `from`, `to` or both, as the user typed them. */
export interface LedgerFilterValue {
    contains?: string;
    oneOf?: string[];
    from?: string;
    to?: string;
}

export type LedgerFilters = Record<string, LedgerFilterValue>;

export interface LedgerColumn<Row = Record<string, unknown>> {
    key: string;
    label: string;
    /** What the column counts, shown from its header on hover or focus. Already translated. */
    tip?: string;
    /** Numbers line up on the right. */
    align?: 'start' | 'end';
    /** In pixels: the table's layout is fixed, so a column keeps its width whatever rows show. */
    width?: number;
    /** In pixels, for a column with no width: it takes the rest of the card, and the table is never narrower than this. */
    minWidth?: number;
    sortable?: boolean;
    /** The direction a first click sorts in: the newest or largest first for dates and numbers. */
    sortFirst?: 'asc' | 'desc';
    filter?: LedgerFilterSpec;
    /** The cell as text, unless the page fills the `cell-{key}` slot. */
    value: (row: Row) => string;
    /**
     * The cell an exported workbook writes, when the page's `cell-{key}` slot shows more than `value` (a status chip, a
     * voided amount): the sheet then says what the table shows. Without it, `value`.
     */
    exportCell?: (row: Row) => SheetCell;
    /** How a filter in force reads on its chip, when not the table's own wording (e.g. formatted dates). */
    describe?: (value: LedgerFilterValue) => string;
}

export interface LedgerSort {
    key: string;
    descending: boolean;
}

/** Where the rows shown sit in the whole list. */
export interface LedgerPage {
    page: number;
    lastPage: number;
    from: number;
    to: number;
    total: number;
}

/** Every word the table shows, translated by the caller. */
export interface LedgerLabels {
    sortBy: (column: string) => string;
    filterBy: (column: string) => string;
    search: string;
    selectAll: string;
    selected: (picked: number, of: number) => string;
    noMatches: string;
    contains: string;
    from: string;
    to: string;
    /** The words of a date filter's fields (`dates` columns); the field's English when left out. Its `choose` is replaced per field by `chooseDateFor`. */
    dateField?: DateFieldText;
    /** A date filter's calendar button for one of its fields, named by the field's own label (`from`, `to`): "Choose a date for From". English when left out. */
    chooseDateFor?: (field: string) => string;
    apply: string;
    cancel: string;
    atLeast: (value: string) => string;
    atMost: (value: string) => string;
    between: (from: string, to: string) => string;
    removeFilter: (chip: string) => string;
    clearAll: string;
    editColumns: string;
    resetColumns: string;
    /** Said when every column is unticked. */
    noColumns: string;
    rowsPerPage: string;
    /** e.g. "1–25 of 38,957 orders" */
    range: (from: number, to: number, total: number) => string;
    /** e.g. "Page 1 of 1,559" */
    page: (page: number, lastPage: number) => string;
    previous: string;
    next: string;
}
