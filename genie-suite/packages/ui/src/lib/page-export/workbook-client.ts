import { aboutLines, cardSheets } from './sources';
import type { AboutLine, CardSheet } from './workbook';

/**
 * The Excel export's round trip with the app's server: the page sends what its cards show, the server writes the
 * workbook on a queue (a long period's rows taking minutes), the page asks after it until it is ready, then fetches
 * it. Each app answers the three requests (`configureWorkbookExport`): the Dashboard's WorkbookExportController, the
 * CDP's; both write the same payload with `genie/export`.
 */

/** Where an export stands, as the server answers. */
export interface WorkbookExportState {
    id: string;
    status: 'queued' | 'writing' | 'ready' | 'failed';
    error: string | null;
}

/** What the page sends for its workbook, less the query string the export is under. */
export interface WorkbookBody {
    title: string;
    about: AboutLine[];
    cards: CardSheet[];
}

/** The page a workbook is of: its path, and its query string (with its `?`, or empty), the page's filters. */
export interface PageAddress {
    path: string;
    search: string;
}

/** The app's three requests. */
export interface WorkbookEndpoints {
    /**
     * Starts the export of the page at `page`: under its filters (the Dashboard's), or as the page it is (the CDP's,
     * whose server decides from the page's route who may export it).
     */
    start: (page: PageAddress, body: WorkbookBody) => Promise<WorkbookExportState>;
    /** Where the export stands. */
    check: (id: string) => Promise<WorkbookExportState>;
    /** The written workbook. */
    download: (id: string) => Promise<Blob>;
}

let endpoints: WorkbookEndpoints | null = null;

/** Set once as the app starts, before any page offers Export. */
export function configureWorkbookExport(next: WorkbookEndpoints): void {
    endpoints = next;
}

/** An export the server could not write, saying why. */
export class WorkbookExportError extends Error {}

/** How often the export is asked after, and for how long at most. */
const POLL_MS = 1000;
const POLL_LIMIT_MS = 20 * 60 * 1000;

function wait(ms: number): Promise<void> {
    return new Promise((resolve) => window.setTimeout(resolve, ms));
}

/**
 * What the server needs to write the page's workbook: the page (its path and filters) and what each card shows. Plain
 * data, so the export frame can hand it to the tab.
 */
export interface WorkbookRequest extends WorkbookBody {
    page: PageAddress;
}

/** The workbook request for the page `root` is in, under that page's filters: for the Default View, the hidden frame's. */
export function workbookRequest(root: Element, title: string): WorkbookRequest {
    const location = root.ownerDocument.defaultView?.location;

    return {
        page: { path: location?.pathname ?? '/', search: location?.search ?? '' },
        title,
        about: aboutLines(),
        cards: cardSheets(root),
    };
}

/** The page's cards as an .xlsx file: a sheet per card, then what was exported. */
export async function writeWorkbook({ page, ...body }: WorkbookRequest): Promise<Blob> {
    if (endpoints === null) {
        throw new Error('The workbook export is not configured (configureWorkbookExport).');
    }

    const { start, check, download } = endpoints;
    let started = await start(page, body);
    const until = Date.now() + POLL_LIMIT_MS;

    while (started.status === 'queued' || started.status === 'writing') {
        if (Date.now() > until) {
            throw new WorkbookExportError('The workbook took too long to write. Try a shorter period.');
        }

        await wait(POLL_MS);
        started = await check(started.id);
    }

    if (started.status === 'failed') {
        throw new WorkbookExportError(started.error ?? 'The workbook could not be written.');
    }

    return download(started.id);
}
