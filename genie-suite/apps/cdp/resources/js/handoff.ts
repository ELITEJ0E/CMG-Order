import { onBeforeUnmount, onMounted } from 'vue';

/**
 * A builder in a builder (CDP prototype v1.1 `builder-frame.js` `BFRAME.handoff`, W8): a Campaign or an Automation
 * builder opens the Segment or Voucher builder in a new tab, sending its tab's id in the link (`&tab=`). What is made
 * there comes back once through localStorage, which both tabs share (sessionStorage is the tab's own), so the opening
 * tab can pick it. The new tab's save comes back to it as the done card (`pages/Handoff/Done.vue`,
 * App\Http\BuilderHandoff), which sends the record.
 */

/** The builder that opens another one, and the field it picks what is made in. */
export type HandoffFrom = 'campaign' | 'automation';
export type HandoffField = 'seg' | 'voucher';

/** Where a builder was opened from, as its link says: posted with its save. */
export type HandoffOpener = { from: HandoffFrom; field: HandoffField; tab: string };

/** What the new tab made and hands back: a Segment saved, or a Voucher created, live (ADR-041 §3). */
export type HandedBack = { kind: 'segment' | 'voucher'; id: number; name: string };

type Message = { data: HandedBack; to: string; at: number };

const KEY = 'cdp.handoff';

/** A hand-off left for a tab that has gone is cleared after an hour. */
const STALE_MS = 3_600_000;

/** Where the tab keeps its id, so a builder that moves on in the tab (Save as Draft) still gets what it asked for. */
const TAB_KEY = 'cdp.handoff.tab';

/** The id of the tab that opens another builder, sent in the link: the same for the tab's life. */
export function handoffTab(): string {
    try {
        const kept = sessionStorage.getItem(TAB_KEY);

        if (kept) {
            return kept;
        }
    } catch {
        // Without session storage, an id for this page.
    }

    const tab = `T${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;

    try {
        sessionStorage.setItem(TAB_KEY, tab);
    } catch {
        // As above.
    }

    return tab;
}

/** The link to the Segment or Voucher builder from a builder, naming it and its tab. */
export function handoffHref(path: string, opener: HandoffOpener): string {
    return `${path}?${new URLSearchParams(opener).toString()}`;
}

/** Where this builder was opened from, or null when it was opened directly. */
export function handoffOpener(search: string = window.location.search): HandoffOpener | null {
    const query = new URLSearchParams(search);
    const from = query.get('from');
    const field = query.get('field');
    const tab = query.get('tab');

    if ((from !== 'campaign' && from !== 'automation') || (field !== 'seg' && field !== 'voucher') || !tab || !/^[A-Za-z0-9]{1,40}$/.test(tab)) {
        return null;
    }

    return { from, field, tab };
}

/** Hands what was made back to the tab that opened this one; false when storage is refused. */
export function sendHandoff(to: string, data: HandedBack): boolean {
    try {
        localStorage.setItem(KEY, JSON.stringify({ data, to, at: Date.now() } satisfies Message));

        return true;
    } catch {
        return false;
    }
}

/** A stored hand-off as this app writes it, or null: the record's kind, a positive id and a name, to a tab. */
function asMessage(value: unknown): Message | null {
    if (typeof value !== 'object' || value === null) {
        return null;
    }

    const { data, to, at } = value as Partial<Record<keyof Message, unknown>>;

    if (typeof to !== 'string' || typeof at !== 'number' || typeof data !== 'object' || data === null) {
        return null;
    }

    const { kind, id, name } = data as Partial<Record<keyof HandedBack, unknown>>;

    if ((kind !== 'segment' && kind !== 'voucher') || typeof id !== 'number' || !Number.isInteger(id) || id <= 0 || typeof name !== 'string') {
        return null;
    }

    return { data: { kind, id, name }, to, at };
}

/**
 * The opening tab: `receive` once for each hand-off sent to it, from the storage event, and a check when the tab is
 * shown or focused in case the event was missed. Returns the tab's id, for its links.
 */
export function useHandoff(receive: (made: HandedBack) => void): string {
    const tab = handoffTab();

    function check(): void {
        let message: Message | null;

        try {
            message = asMessage(JSON.parse(localStorage.getItem(KEY) ?? 'null'));
        } catch {
            message = null;
        }

        if (!message) {
            // Nothing, or not a hand-off this app wrote: a malformed one is dropped, never picked.
            if (localStorage.getItem(KEY) !== null) {
                forget();
            }

            return;
        }

        // Sent to another tab: left for it, unless it is over an hour old and that tab has gone.
        if (message.to !== tab) {
            if (Date.now() - (message.at || 0) > STALE_MS) {
                forget();
            }

            return;
        }

        forget();
        receive(message.data);
    }

    const onStorage = (event: StorageEvent): void => {
        if (!event.key || event.key === KEY) {
            check();
        }
    };
    const onVisible = (): void => {
        if (!document.hidden) {
            check();
        }
    };

    onMounted(() => {
        window.addEventListener('storage', onStorage);
        document.addEventListener('visibilitychange', onVisible);
        window.addEventListener('focus', check);
        check();
    });

    onBeforeUnmount(() => {
        window.removeEventListener('storage', onStorage);
        document.removeEventListener('visibilitychange', onVisible);
        window.removeEventListener('focus', check);
    });

    return tab;
}

function forget(): void {
    try {
        localStorage.removeItem(KEY);
    } catch {
        // Nothing to clear without storage.
    }
}
