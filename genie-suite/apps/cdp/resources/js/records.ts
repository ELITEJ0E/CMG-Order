import { router } from '@inertiajs/vue3';
import { shallowRef } from 'vue';
import type { Toast } from '@/types/cdp';

/**
 * Records and their slide-in (CDP hi-fi v1.0 `slidein.js` `recordSlide`, `shell.js` `openRecord`): a row that names a
 * Member, an order, a Segment, a Voucher, a tier, a Campaign or an Automation opens the record's own page in a 400 wide
 * slide-in over the list, with Open Full Page one click away. The slide-in holds the page itself, loaded in a frame with `?embed=1` (the embedded page
 * leaves out the sidebar and the top bar), so the two cannot drift apart. The list's URL names the record open over it
 * (`?preview=member:<id>`): Back closes it, a reload opens it again.
 */
export type RecordKind = 'member' | 'order' | 'segment' | 'voucher' | 'tier' | 'campaign' | 'automation';

export type RecordTarget = { kind: RecordKind; id: string };

/** Each record's page; anything under it (an edit page, a Segment's library) is not a record. */
const PAGES: Record<RecordKind, { pattern: RegExp; path: (id: string) => string }> = {
    member: { pattern: /^\/members\/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})$/i, path: (id) => `/members/${id}` },
    order: { pattern: /^\/transactions\/(\d+)$/, path: (id) => `/transactions/${id}` },
    segment: { pattern: /^\/segments\/(\d+)$/, path: (id) => `/segments/${id}` },
    voucher: { pattern: /^\/vouchers\/(\d+)$/, path: (id) => `/vouchers/${id}` },
    // A tier's page (HITL 3 group C, C1), by its code.
    tier: { pattern: /^\/loyalty\/tiers\/([A-Z][A-Z0-9_]{0,29})$/, path: (id) => `/loyalty/tiers/${id}` },
    // A Campaign's page (K7); a draft opens the builder, a full page.
    campaign: { pattern: /^\/campaigns\/(\d+)$/, path: (id) => `/campaigns/${id}` },
    // An Automation's page (K8c).
    automation: { pattern: /^\/automations\/(\d+)$/, path: (id) => `/automations/${id}` },
};

const KINDS = Object.keys(PAGES) as RecordKind[];

/** The name on every message between a record page in its frame and the page around it. */
const CHANNEL = 'cdp-record';

/** The frame's name, so the page in it knows it is a slide-in's. */
export const FRAME_NAME = 'cdp-record';

function parse(url: string): URL {
    return new URL(url, window.location.origin);
}

/** The record a link opens, or null when it opens anything else. Its query (a way back, a tab) is the page's own. */
export function recordOf(href: string): RecordTarget | null {
    const url = parse(href);

    if (url.origin !== window.location.origin) {
        return null;
    }

    for (const kind of KINDS) {
        const match = url.pathname.match(PAGES[kind].pattern);

        if (match) {
            return { kind, id: match[1] };
        }
    }

    return null;
}

export function recordPath(target: RecordTarget): string {
    return PAGES[target.kind].path(target.id);
}

/** The record open over this page (its `preview`), or null. */
export function previewOf(url: string): RecordTarget | null {
    const value = parse(url).searchParams.get('preview') ?? '';
    const [kind, id] = value.split(':', 2) as [string, string | undefined];

    if (!id || !(KINDS as string[]).includes(kind)) {
        return null;
    }

    return recordOf(PAGES[kind as RecordKind].path(id));
}

/** The URL with this record open over it, or none: the rest of its query as it is. */
export function withPreview(url: string, target: RecordTarget | null): string {
    const next = parse(url);

    if (target) {
        next.searchParams.set('preview', `${target.kind}:${target.id}`);
    } else {
        next.searchParams.delete('preview');
    }

    return next.pathname + next.search + next.hash;
}

/** The page's own query, less the record open over it: what a link back to this page carries. */
export function searchWithoutPreview(url: string): string {
    const query = parse(url);
    query.searchParams.delete('preview');

    return query.search;
}

/**
 * This page is a record in a slide-in's frame. Read once, as the app starts: a visit inside the frame drops `embed`
 * from the URL, and the page stays embedded.
 */
export const embedded: boolean =
    typeof window !== 'undefined' && window.parent !== window && window.name === FRAME_NAME && new URLSearchParams(window.location.search).get('embed') === '1';

/** The frame's address for a record page. */
export function embedUrl(href: string): string {
    const url = parse(href);
    url.searchParams.set('embed', '1');

    return url.pathname + url.search + url.hash;
}

/**
 * A message from the record in the frame to the slide-in around it. `page` carries the record's name, and a Member's
 * initials for the title bar's tile. `toast` is a toast the record raised, shown on the window (v1.1 `slidein.js`).
 * `lift` asks for the frame to cover the window while a dialog is up in it, and `lift-ready` says its page is pinned
 * where the slide-in was.
 */
export type RecordMessage =
    | { channel: typeof CHANNEL; type: 'page'; url: string; title: string; initials: string | null }
    | { channel: typeof CHANNEL; type: 'visit'; url: string }
    | { channel: typeof CHANNEL; type: 'changed' }
    | { channel: typeof CHANNEL; type: 'close' }
    | { channel: typeof CHANNEL; type: 'toast'; toast: Toast }
    | { channel: typeof CHANNEL; type: 'lift'; on: boolean }
    | { channel: typeof CHANNEL; type: 'lift-ready' };

/**
 * A message from the slide-in to the record in its frame: where the frame sits on the window (`lift-rect`, as `lift`
 * asked), the frame grown to the window or back (`lifted`, `unlifted`), and `reload` after a change made on the window
 * (an Undo) that the record shows.
 */
export type FrameMessage =
    | { channel: typeof CHANNEL; type: 'lift-rect'; left: number; top: number; width: number; height: number }
    | { channel: typeof CHANNEL; type: 'lifted' }
    | { channel: typeof CHANNEL; type: 'unlifted' }
    | { channel: typeof CHANNEL; type: 'reload' };

type Body<M> = M extends unknown ? Omit<M, 'channel'> : never;

function tell(message: Body<RecordMessage>): void {
    window.parent.postMessage({ channel: CHANNEL, ...message }, window.location.origin);
}

/** Tells the record in the frame. */
export function tellFrame(frame: HTMLIFrameElement | null, message: Body<FrameMessage>): void {
    frame?.contentWindow?.postMessage({ channel: CHANNEL, ...message }, window.location.origin);
}

/** The message, when it is one from the record in this page's slide-in. */
export function readMessage(event: MessageEvent, frame: HTMLIFrameElement | null): RecordMessage | null {
    const data = event.data as Partial<RecordMessage> | null;

    if (!frame || event.source !== frame.contentWindow || event.origin !== window.location.origin || data?.channel !== CHANNEL) {
        return null;
    }

    return data as RecordMessage;
}

/** The message, when this page is a record in a frame and the slide-in around it sent it. */
function readFrameMessage(event: MessageEvent): FrameMessage | null {
    const data = event.data as Partial<FrameMessage> | null;

    if (event.source !== window.parent || event.origin !== window.location.origin || data?.channel !== CHANNEL) {
        return null;
    }

    return data as FrameMessage;
}

/** A toast raised by the record in a frame: the window around it shows it (v1.1 `shell.js` `__esToast`). */
export function forwardToast(toast: Toast): void {
    // A plain copy: the page's props are reactive proxies, which a message cannot carry.
    tell({ type: 'toast', toast: { ...toast } });
}

/** What opened the slide-in: the name to head it with until the page says, and where focus goes back on close. */
export type RecordOpener = { href: string; title: string | null; opener: HTMLElement | null };

/** Set as a record opens from a row, read by the slide-in. */
export const opening = shallowRef<RecordOpener | null>(null);

/**
 * Opens a record in its slide-in over this page. Inside a slide-in, the page around it does: the slide-in moves to
 * that record.
 */
export function openRecord(href: string, options: { title?: string | null; opener?: HTMLElement | null } = {}): void {
    const target = recordOf(href);

    if (embedded) {
        tell({ type: 'visit', url: href });

        return;
    }

    if (!target) {
        router.visit(href);

        return;
    }

    opening.value = { href, title: options.title ?? null, opener: options.opener ?? (document.activeElement as HTMLElement | null) };
    router.push({ url: withPreview(window.location.href, target), preserveState: true, preserveScroll: true });
}

/** A plain click: no new tab, window or download asked for. */
export function isPlainClick(event: MouseEvent): boolean {
    return event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;
}

/**
 * Tells the slide-in which record its frame shows now, and its name as the page heads it. A save that ends on a page
 * that is not a record (a page left behind, back on a list) is the window's to show.
 */
export function reportPage(): void {
    if (!embedded) {
        return;
    }

    const url = window.location.pathname + window.location.search;

    if (!recordOf(url)) {
        tell({ type: 'visit', url });

        return;
    }

    const heading = document.querySelector('[data-record-name]');
    tell({ type: 'page', url, title: heading?.textContent?.trim() ?? '', initials: heading?.getAttribute('data-record-initials') || null });
}

/**
 * A modal dialog open in the page: reka draws one as `role="dialog"` or `alertdialog`, a popover too, but a popover
 * sits in its popper wrapper and stays in the frame.
 */
function dialogOpen(): boolean {
    return [...document.querySelectorAll('[role="dialog"], [role="alertdialog"]')].some((element) => !element.closest('[data-reka-popper-content-wrapper]'));
}

/**
 * A dialog opened in the record covers the window, at its usual width, not the 400 wide frame (v1.1 `shell.js` `lift`,
 * `slidein.js`): the page is pinned where the frame sits on the window, the slide-in grows the frame to the window, and
 * the dialog shows; once the dialog has gone (after its closing animation) the frame goes back. The pin is written so
 * that it draws the same before and after the frame grows (`html.cdp-lifted` in components.css), and the dialog stays
 * hidden until the frame has grown, so neither move shows.
 */
function liftForDialogs(): void {
    const root = document.documentElement;
    const app = document.getElementById('app');
    let state: 'down' | 'asking' | 'up' | 'dropping' = 'down';
    let scrolled = 0;

    function check(): void {
        const wanted = dialogOpen();

        if (wanted && state === 'down') {
            state = 'asking';
            root.classList.add('cdp-lifting');
            tell({ type: 'lift', on: true });
        } else if (!wanted && state === 'up') {
            state = 'dropping';
            tell({ type: 'lift', on: false });
        }
    }

    window.addEventListener('message', (event) => {
        const message = readFrameMessage(event);

        if (message?.type === 'lift-rect' && state === 'asking') {
            scrolled = window.scrollY;
            root.style.setProperty('--lift-l', `${message.left}px`);
            root.style.setProperty('--lift-t', `${message.top}px`);
            root.style.setProperty('--lift-w', `${message.width}px`);
            root.style.setProperty('--lift-h', `${message.height}px`);
            root.classList.add('cdp-lifted');
            app?.scrollTo(0, scrolled);
            tell({ type: 'lift-ready' });
        } else if (message?.type === 'lifted' && state === 'asking') {
            state = 'up';
            root.classList.remove('cdp-lifting');
            // The dialog may have closed while the frame grew.
            check();
        } else if (message?.type === 'unlifted' && state === 'dropping') {
            state = 'down';
            scrolled = app?.scrollTop ?? scrolled;
            root.classList.remove('cdp-lifted');
            window.scrollTo(0, scrolled);
            check();
        }
    });

    let queued = false;
    new MutationObserver(() => {
        if (!queued) {
            queued = true;
            window.requestAnimationFrame(() => {
                queued = false;
                check();
            });
        }
    }).observe(document.body, { childList: true, subtree: true });
}

/**
 * The record page in a frame: it talks to the slide-in around it. A visit to another page goes to the window around
 * it (another record moves the slide-in to it; anything else closes it and goes there); a visit within the page (a
 * tab, the next page of a list, a saved form) stays. A change saved here redraws the page behind at once. Escape
 * closes the slide-in, unless a dialog or menu in the page takes it. A dialog covers the window; a change made on the
 * window (an Undo) reloads the record.
 */
export function startEmbedded(): void {
    if (!embedded) {
        return;
    }

    document.documentElement.classList.add('cdp-embed');

    router.on('before', ({ detail: { visit } }) => {
        if (visit.method === 'get' && visit.url.pathname !== window.location.pathname) {
            tell({ type: 'visit', url: visit.url.pathname + visit.url.search + visit.url.hash });

            return false;
        }
    });

    router.on('finish', ({ detail: { visit } }) => {
        if (visit.method !== 'get' && visit.completed) {
            tell({ type: 'changed' });
        }
    });

    // On a visit within the page; the layout reports a page as it mounts, since the first page loads after this.
    router.on('navigate', () => window.requestAnimationFrame(reportPage));

    window.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !event.defaultPrevented && !document.querySelector('[data-dismissable-layer]')) {
            tell({ type: 'close' });
        }
    });

    window.addEventListener('message', (event) => {
        if (readFrameMessage(event)?.type === 'reload') {
            router.reload();
        }
    });

    liftForDialogs();
}
