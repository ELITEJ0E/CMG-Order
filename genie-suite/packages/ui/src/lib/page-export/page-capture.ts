import { snapdom } from '@zumer/snapdom';
import { imagePdf } from './image-pdf';
import type { PdfPage } from './image-pdf';
import { A4_LANDSCAPE, A4_MARGIN, a4PageRows, pageBands } from './pdf-pages';
import type { Band, RowKind } from './pdf-pages';
import { workbookRequest, writeWorkbook } from './workbook-client';
import type { WorkbookRequest } from './workbook-client';

/**
 * The page export's capture (the top bar's Export): the page's export root
 * as an image cut across A4 pages, in the gaps between cards
 * (`lib/pdf-pages.ts`). Used in the tab
 * for Current View, and in the export frame for Default View
 * (`lib/export-frame.ts`), so both come out alike.
 */

export const EXPORT_ROOT_SELECTOR = '[data-page-export-root]';
const EXCLUDE_SELECTOR = '[data-page-export-exclude]';
/** A deferred card still loading its figures (the Dashboard's `DeferredTile`). */
const LOADING_SELECTOR = '[data-deferred][aria-busy="true"]';
/** How long a page just shown for the export is given to draw its charts. */
export const SETTLE_MS = 800;
/** The longest an export waits for the page's cards. */
const LOADING_LIMIT_MS = 15_000;

/**
 * PDF is the page as an image cut across A4 pages, in the gaps between
 * cards (HITL 2 b); Excel is the cards' figures, a sheet each. A page offers
 * both or neither (`useExportPage`).
 */
export const EXPORT_FORMATS = ['pdf', 'xlsx'] as const;
export type ExportFormat = (typeof EXPORT_FORMATS)[number];

export function isExportFormat(value: unknown): value is ExportFormat {
    return EXPORT_FORMATS.includes(value as ExportFormat);
}

/** How far two colours may differ and still read as one. */
const COLOUR_TOLERANCE = 6;
/**
 * The most changes of colour along a row that still has no text or drawing
 * on it: a card's shadow, border and fill on each side, a table's columns.
 * A row through a line of text changes colour hundreds of times.
 */
const QUIET_CHANGES = 32;
/** Rows read from the canvas at a time while looking for blank ones. */
const SCAN_ROWS = 256;
const JPEG_QUALITY = 0.92;

/** A finished export, ready to save. */
export interface ExportFile {
    blob: Blob;
    filename: string;
}

type StyleSnapshot = {
    element: HTMLElement;
    overflow: string;
    overflowX: string;
    overflowY: string;
    height: string;
    maxHeight: string;
};

export function slugifyFilename(title: string): string {
    const slug = title
        .trim()
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

    return slug || 'page-export';
}

function resolveBackgroundColor(element: Element): string {
    const color = getComputedStyle(element).backgroundColor;

    if (!color || color === 'rgba(0, 0, 0, 0)' || color === 'transparent') {
        return getComputedStyle(document.body).backgroundColor || '#ffffff';
    }

    return color;
}

function isScrollable(element: HTMLElement): boolean {
    const style = getComputedStyle(element);
    const overflowY = style.overflowY;
    const overflowX = style.overflowX;
    const canScrollY =
        /(auto|scroll|hidden)/.test(overflowY) &&
        element.scrollHeight > element.clientHeight + 1;
    const canScrollX =
        /(auto|scroll|hidden)/.test(overflowX) &&
        element.scrollWidth > element.clientWidth + 1;

    return canScrollY || canScrollX;
}

function expandScrollContainers(root: HTMLElement): () => void {
    const snapshots: StyleSnapshot[] = [];
    // Deepest first: a container's scroll height is only final once the
    // scroll boxes inside it have grown to their content.
    const candidates = [
        root,
        ...Array.from(root.querySelectorAll<HTMLElement>('*')),
    ].reverse();

    for (const element of candidates) {
        if (
            element.matches(EXCLUDE_SELECTOR) ||
            element.closest(EXCLUDE_SELECTOR)
        ) {
            continue;
        }

        if (!isScrollable(element)) {
            continue;
        }

        snapshots.push({
            element,
            overflow: element.style.overflow,
            overflowX: element.style.overflowX,
            overflowY: element.style.overflowY,
            height: element.style.height,
            maxHeight: element.style.maxHeight,
        });

        element.style.overflow = 'visible';
        element.style.overflowX = 'visible';
        element.style.overflowY = 'visible';
        element.style.height = `${Math.max(element.scrollHeight, element.offsetHeight)}px`;
        element.style.maxHeight = 'none';
    }

    return () => {
        for (const snapshot of snapshots) {
            snapshot.element.style.overflow = snapshot.overflow;
            snapshot.element.style.overflowX = snapshot.overflowX;
            snapshot.element.style.overflowY = snapshot.overflowY;
            snapshot.element.style.height = snapshot.height;
            snapshot.element.style.maxHeight = snapshot.maxHeight;
        }
    };
}

export function nextFrame(): Promise<void> {
    return new Promise((resolve) => requestAnimationFrame(() => resolve()));
}

export function wait(ms: number): Promise<void> {
    return new Promise((resolve) => window.setTimeout(resolve, ms));
}

/** True while a card under `root` is still loading its figures. */
export function isLoading(root: HTMLElement): boolean {
    return root.querySelector(LOADING_SELECTOR) !== null;
}

/**
 * Wait until no card under `root` is loading: a deferred card
 * (`DeferredTile`) is `aria-busy` until its figures arrive. True when it
 * settled in time, false otherwise.
 */
export async function loaded(root: HTMLElement): Promise<boolean> {
    const until = Date.now() + LOADING_LIMIT_MS;

    while (isLoading(root)) {
        if (Date.now() > until) {
            return false;
        }

        await wait(100);
    }

    return true;
}

export function saveFile({ blob, filename }: ExportFile): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/** Capture the page's export root as a file in `format`. */
export async function capture(
    root: HTMLElement,
    title: string,
    format: ExportFormat,
): Promise<ExportFile> {
    if (format === 'xlsx') {
        return {
            blob: await writeWorkbook(workbookRequest(root, title)),
            filename: `${slugifyFilename(title)}.xlsx`,
        };
    }

    const restoreScroll = expandScrollContainers(root);

    try {
        // Let the browser apply the expanded layout before capture.
        await nextFrame();
        const background = resolveBackgroundColor(root);

        const result = await snapdom(root, {
            embedFonts: true,
            scale: Math.min(window.devicePixelRatio || 1, 2),
            backgroundColor: background,
            exclude: [EXCLUDE_SELECTOR],
            excludeMode: 'remove',
        });
        const pages = await a4Pages(await result.toCanvas(), background);

        return {
            blob: new Blob([imagePdf(pages) as BlobPart], {
                type: 'application/pdf',
            }),
            filename: `${slugifyFilename(title)}.pdf`,
        };
    } finally {
        restoreScroll();
    }
}

/**
 * The capture cut across A4 pages, across the page's width inside its
 * margins, each band at the top of its page (`pageBands`).
 */
async function a4Pages(
    canvas: HTMLCanvasElement,
    background: string,
): Promise<PdfPage[]> {
    const kinds = rowKinds(canvas, background);
    const bands = pageBands(
        canvas.height,
        a4PageRows(canvas.width),
        (row) => ROW_KINDS[kinds[row]],
    );
    const across = A4_LANDSCAPE.width - A4_MARGIN * 2;
    const pointsPerPixel = across / canvas.width;
    const pages: PdfPage[] = [];

    for (const band of bands) {
        const down = (band[1] - band[0]) * pointsPerPixel;

        pages.push({
            image: await jpegOf(canvas, band, background),
            pageWidth: A4_LANDSCAPE.width,
            pageHeight: A4_LANDSCAPE.height,
            place: {
                x: A4_MARGIN,
                y: A4_LANDSCAPE.height - A4_MARGIN - down,
                width: across,
                height: down,
            },
        });
    }

    return pages;
}

/** The background as the canvas draws it, red, green and blue. */
function backgroundRgb(background: string): [number, number, number] {
    const swatch = document.createElement('canvas');
    swatch.width = 1;
    swatch.height = 1;
    const context = swatch.getContext('2d');

    if (!context) {
        throw new Error('The capture could not be read.');
    }

    context.fillStyle = background;
    context.fillRect(0, 0, 1, 1);
    const [r, g, b] = context.getImageData(0, 0, 1, 1).data;

    return [r, g, b];
}

const ROW_KINDS: RowKind[] = ['ink', 'quiet', 'blank'];

/**
 * What each of the canvas's rows holds, as an index into `ROW_KINDS`: only
 * the background across its whole width (blank), few changes of colour
 * (quiet), or text and drawing (ink).
 */
function rowKinds(canvas: HTMLCanvasElement, background: string): Uint8Array {
    const context = canvas.getContext('2d', { willReadFrequently: true });

    if (!context) {
        throw new Error('The capture could not be read.');
    }

    const [r, g, b] = backgroundRgb(background);
    const kinds = new Uint8Array(canvas.height);
    const near = (value: number, wanted: number) =>
        Math.abs(value - wanted) <= COLOUR_TOLERANCE;
    const stride = canvas.width * 4;

    for (let top = 0; top < canvas.height; top += SCAN_ROWS) {
        const rows = Math.min(SCAN_ROWS, canvas.height - top);
        const { data } = context.getImageData(0, top, canvas.width, rows);

        for (let row = 0; row < rows; row++) {
            const first = row * stride;
            let blank = true;
            let changes = 0;

            for (let at = first; at < first + stride; at += 4) {
                if (
                    blank &&
                    !(
                        near(data[at], r) &&
                        near(data[at + 1], g) &&
                        near(data[at + 2], b)
                    )
                ) {
                    blank = false;
                }

                if (
                    at > first &&
                    !(
                        near(data[at], data[at - 4]) &&
                        near(data[at + 1], data[at - 3]) &&
                        near(data[at + 2], data[at - 2])
                    ) &&
                    ++changes > QUIET_CHANGES
                ) {
                    break;
                }
            }

            kinds[top + row] = blank ? 2 : changes <= QUIET_CHANGES ? 1 : 0;
        }
    }

    return kinds;
}

/**
 * The canvas's rows in `band` as a JPEG, over the background: JPEG has no
 * transparency, so anything left clear would come out black.
 */
async function jpegOf(
    canvas: HTMLCanvasElement,
    [start, end]: Band,
    background: string,
): Promise<PdfPage['image']> {
    const slice = document.createElement('canvas');
    slice.width = canvas.width;
    slice.height = end - start;
    const context = slice.getContext('2d');

    if (!context) {
        throw new Error('The capture could not be drawn.');
    }

    context.fillStyle = background;
    context.fillRect(0, 0, slice.width, slice.height);
    context.drawImage(
        canvas,
        0,
        start,
        canvas.width,
        slice.height,
        0,
        0,
        slice.width,
        slice.height,
    );

    const jpeg = await new Promise<Blob>((resolve, reject) =>
        slice.toBlob(
            (blob) =>
                blob
                    ? resolve(blob)
                    : reject(new Error('JPEG encoding failed.')),
            'image/jpeg',
            JPEG_QUALITY,
        ),
    );

    return {
        jpeg: new Uint8Array(await jpeg.arrayBuffer()),
        pixelWidth: slice.width,
        pixelHeight: slice.height,
    };
}

/**
 * Wait for the page's cards, giving charts just filled in a moment to draw.
 */
async function whenLoaded(root: HTMLElement, settle: boolean): Promise<void> {
    const waited = isLoading(root);

    if (!(await loaded(root))) {
        throw new Error("The page's cards did not finish loading.");
    }

    if (settle || waited) {
        await wait(SETTLE_MS);
    }
}

/** Once the page's cards have loaded, capture the export root. */
export async function captureWhenLoaded(
    root: HTMLElement,
    title: string,
    format: ExportFormat,
    { settle = false }: { settle?: boolean } = {},
): Promise<ExportFile> {
    await whenLoaded(root, settle);

    return capture(root, title, format);
}

/**
 * Once the page's cards have loaded, what the server needs to write its
 * workbook (the export frame hands it to the tab, which waits for the file).
 */
export async function workbookWhenLoaded(
    root: HTMLElement,
    title: string,
): Promise<WorkbookRequest> {
    await whenLoaded(root, true);

    return workbookRequest(root, title);
}
