import { readonly, ref, watch } from 'vue';
import { openGuide } from '@/how-to-read';
import { xsrfToken } from '@/http';
import { __ } from '@/i18n';

/** The module an alert belongs to, named in its time line (prototype v1.1 `MODS`). */
export type NotificationModule = 'members' | 'campaigns' | 'vouchers' | 'loyalty';

/** One alert (App\Home\Notifications): derived from the Tenant's data, its words composed by the server. */
export type Notification = {
    /** Stable while the alert says the same thing; read state is kept by it. */
    id: string;
    module: NotificationModule;
    /** The day it is about (`Y-m-d`). */
    day: string;
    title: string;
    /** "6 Dec 2026", "as at 6 Dec 2026", "940 of 1,000", "rejected". */
    when: string;
    line: string;
    href: string;
};

export function moduleLabel(module: NotificationModule): string {
    return {
        members: __('Members'),
        campaigns: __('Campaigns'),
        vouchers: __('Vouchers'),
        loyalty: __('Loyalty Programme'),
    }[module];
}

/**
 * The top bar's notifications (prototype v1.1 `wireBell`): the alerts, whether any is unread (the bell's dot), and
 * whether the panel is open. Module state, since every page draws its own top bar: the list is fetched again only
 * after a minute, so moving between pages does not flash the dot. One docked panel at a time: opening a How to read
 * guide closes the notifications, and opening them closes the guide.
 */
const items = ref<Notification[]>([]);
const unread = ref(false);
const loaded = ref(false);
const open = ref(false);
let fetchedAt = 0;
let pending: Promise<void> | null = null;

const STALE_MS = 60_000;

function headers(): HeadersInit {
    return { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken() };
}

/** Fetches the alerts unless they were fetched within the minute (or `force`). A failure keeps the last list. */
export function loadNotifications(force = false): Promise<void> {
    if (pending) {
        return pending;
    }

    if (!force && Date.now() - fetchedAt < STALE_MS) {
        return Promise.resolve();
    }

    pending = (async () => {
        try {
            const response = await fetch('/notifications', { headers: headers(), credentials: 'same-origin' });

            if (!response.ok) {
                return;
            }

            const body = (await response.json()) as { items: Notification[]; unread: boolean };
            items.value = body.items;
            unread.value = open.value ? false : body.unread;
            loaded.value = true;
            fetchedAt = Date.now();

            if (open.value) {
                void markRead();
            }
        } catch {
            // Offline or the server is down: the bell keeps what it had.
        } finally {
            pending = null;
        }
    })();

    return pending;
}

/** Opening the panel marks every alert shown as read (prototype: `cdp.notiread`), for this person. */
async function markRead(): Promise<void> {
    const ids = items.value.map((item) => item.id);
    unread.value = false;

    if (ids.length === 0) {
        return;
    }

    try {
        await fetch('/notifications/read', {
            method: 'POST',
            headers: { ...headers(), 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ ids }),
        });
    } catch {
        // Read again next time: the dot comes back on the next fetch.
    }
}

export function setNotificationsOpen(next: boolean): void {
    if (next === open.value) {
        return;
    }

    open.value = next;

    if (next) {
        openGuide.value = null;
        // The dot goes at once; the list is fetched again and what it shows is marked read (loadNotifications).
        unread.value = false;
        void loadNotifications(true);
    }
}

watch(openGuide, (guide) => {
    if (guide !== null) {
        open.value = false;
    }
});

export function useNotifications() {
    return {
        items: readonly(items),
        unread: readonly(unread),
        loaded: readonly(loaded),
        open: readonly(open),
    };
}
