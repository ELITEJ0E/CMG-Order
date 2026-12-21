import type { ExportFile, ExportFormat } from './page-capture';
import { EXPORT_ROOT_SELECTOR, captureWhenLoaded, isExportFormat, slugifyFilename, wait, workbookWhenLoaded } from './page-capture';
import { writeWorkbook } from './workbook-client';
import type { WorkbookRequest } from './workbook-client';

/**
 * Default View's export without moving the tab: the page at its default
 * filters loads in a hidden frame of the window's size, which captures
 * itself (`lib/page-capture.ts`, as Current View does in the tab) and hands
 * the file back. The tab keeps its filters and figures throughout: no flash.
 *
 * The request rides in the frame's `window.name`, so the frame needs no
 * message from the tab and there is nothing to race. The frame is
 * same-origin and in the same tab, so it shares the tab's session storage:
 * the app skips what would write the tab's state there (Back's trail, in
 * each app's `app.ts`).
 */

const NAME_PREFIX = 'genie-export:';
const DONE = 'genie-export:done';
const FAILED = 'genie-export:failed';
const WORKBOOK = 'genie-export:workbook';
/** The longest the frame waits for its page to show the export root. */
const ROOT_LIMIT_MS = 20_000;
/**
 * The longest the tab waits for the frame's file, or for an Excel export's
 * cards (the tab then waits on the server for the workbook itself).
 */
const FRAME_LIMIT_MS = 60_000;

interface ExportRequest {
    title: string;
    format: ExportFormat;
}

type ExportReply =
    | { type: typeof DONE; file: ExportFile }
    | { type: typeof WORKBOOK; workbook: WorkbookRequest }
    | { type: typeof FAILED; reason: string };

function request(): ExportRequest | null {
    if (window.parent === window || !window.name.startsWith(NAME_PREFIX)) {
        return null;
    }

    try {
        const parsed = JSON.parse(window.name.slice(NAME_PREFIX.length));

        return typeof parsed?.title === 'string' &&
            isExportFormat(parsed.format)
            ? { title: parsed.title, format: parsed.format }
            : null;
    } catch {
        return null;
    }
}

/** True in the export frame: the app runs only to be captured. */
export function isExportFrame(): boolean {
    return request() !== null;
}

/**
 * In the tab: show `url` in a hidden frame the window's size, capture it
 * there and return the file. For Excel the frame reads the cards and the
 * tab has the server write the workbook. The frame is removed however it
 * ends.
 */
export function captureInFrame(
    url: string,
    title: string,
    format: ExportFormat,
): Promise<ExportFile> {
    const frame = document.createElement('iframe');
    frame.name = `${NAME_PREFIX}${JSON.stringify({ title, format } satisfies ExportRequest)}`;
    frame.src = url;
    frame.tabIndex = -1;
    frame.setAttribute('aria-hidden', 'true');
    // Laid out and drawn, as the capture needs, but never seen or touched.
    Object.assign(frame.style, {
        position: 'fixed',
        top: '0',
        left: '0',
        width: `${window.innerWidth}px`,
        height: `${window.innerHeight}px`,
        border: '0',
        opacity: '0',
        pointerEvents: 'none',
        zIndex: '-1',
    });

    return new Promise<ExportFile>((resolve, reject) => {
        const timer = window.setTimeout(
            () =>
                finish(() => reject(new Error('The export frame timed out.'))),
            FRAME_LIMIT_MS,
        );

        function finish(settle: () => void): void {
            window.clearTimeout(timer);
            window.removeEventListener('message', onMessage);
            frame.remove();
            settle();
        }

        function onMessage(event: MessageEvent<ExportReply>): void {
            if (
                event.source !== frame.contentWindow ||
                event.origin !== window.location.origin
            ) {
                return;
            }

            const reply = event.data;

            if (reply?.type === DONE) {
                finish(() => resolve(reply.file));
            } else if (reply?.type === WORKBOOK) {
                // The frame has read the cards; the workbook is the server's to write.
                finish(() =>
                    resolve(
                        writeWorkbook(reply.workbook).then((blob) => ({
                            blob,
                            filename: `${slugifyFilename(title)}.xlsx`,
                        })),
                    ),
                );
            } else if (reply?.type === FAILED) {
                finish(() => reject(new Error(reply.reason)));
            }
        }

        window.addEventListener('message', onMessage);
        document.body.append(frame);
    });
}

async function exportRoot(): Promise<HTMLElement> {
    const until = Date.now() + ROOT_LIMIT_MS;

    for (;;) {
        const root = document.querySelector(EXPORT_ROOT_SELECTOR);

        if (root instanceof HTMLElement) {
            return root;
        }

        if (Date.now() > until) {
            throw new Error('The page did not show in the export frame.');
        }

        await wait(100);
    }
}

/**
 * In the export frame: once the page shows, wait for its cards, capture it
 * and post the file to the tab.
 */
export async function serveExportFrame(): Promise<void> {
    const wanted = request();

    if (wanted === null) {
        return;
    }

    const reply = (message: ExportReply) =>
        window.parent.postMessage(message, window.location.origin);

    try {
        const root = await exportRoot();

        if (wanted.format === 'xlsx') {
            reply({
                type: WORKBOOK,
                workbook: await workbookWhenLoaded(root, wanted.title),
            });

            return;
        }

        await document.fonts.ready;
        const file = await captureWhenLoaded(
            root,
            wanted.title,
            wanted.format,
            { settle: true },
        );
        reply({ type: DONE, file });
    } catch (error) {
        reply({
            type: FAILED,
            reason: error instanceof Error ? error.message : String(error),
        });
    }
}
