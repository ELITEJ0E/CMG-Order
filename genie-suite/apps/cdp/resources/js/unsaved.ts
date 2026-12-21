import { router } from '@inertiajs/vue3';
import type { ComputedRef } from 'vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { __ } from '@/i18n';

/**
 * Unsaved work and Leave Without Saving? (CDP prototype v1.1 `shell.js` `__leave`, `builder-frame.js`
 * `BFRAME.status/track/saved/leave`). Every editor says whether it holds unsaved work, and while any editor on the page
 * does, leaving the page asks first: Keep Editing stays with the work, Leave goes where staff asked. A link, the
 * sidebar, Cancel, Back to and the browser's Back or Forward ask in the page's own dialog (`LeaveDialog`, in the
 * layout); closing or reloading the tab asks the browser's own question. Saving (any visit but a GET), a visit within
 * the page (a tab, a query, a record's slide-in) and a page with nothing changed go ahead without asking. Back and
 * Forward ask even within the page, since Inertia draws the page again from the history entry, without the work. An
 * editor inside the page, such as a sheet that edits a copy, asks the same question before it closes over unsaved work
 * (`confirm`).
 */

/** What the guard reads of a visit about to start. */
type Visit = { method: string; url: URL; replace: boolean };

/** Each editor on the page, as whether it holds unsaved work now. */
const editors = new Set<() => boolean>();

/** The open question's answer, while Leave Without Saving? is asked. */
const pending = ref<((leave: boolean) => void) | null>(null);

/** Set once staff chose Leave, until the page they asked for is drawn, so the page going away never asks again. */
let leaving = false;
let stopListening: (() => void) | null = null;

/** A tab's history entry, as the Navigation API names it. */
type Entry = { key: string; index: number };

/**
 * The tab's history (the Navigation API), to tell how far Back or Forward went and step back as far. A browser
 * without it lets Back and Forward go without asking.
 */
const navigation = typeof window === 'undefined' ? undefined : (window as Window & { navigation?: EventTarget & { currentEntry: Entry | null } }).navigation;

/** The entry the tab is on and the one it was on before, kept as it moves. */
let current: Entry | null = null;
let previous: Entry | null = null;

/** What the guard's own step through history is for: putting the page back before it asks, or Leave. */
let stepping: { then: () => void } | 'leave' | null = null;

function unsaved(): boolean {
    for (const dirty of editors) {
        if (dirty()) {
            return true;
        }
    }

    return false;
}

/** Asks Leave Without Saving?; true when staff chose Leave. A question already open is answered Keep Editing. */
function ask(): Promise<boolean> {
    pending.value?.(false);

    return new Promise((resolve) => {
        const answer = (leave: boolean): void => {
            if (pending.value === answer) {
                pending.value = null;
            }

            resolve(leave);
        };
        pending.value = answer;
    });
}

/** Whether Leave Without Saving? is being asked: the dialog shows while it is. */
export const asking: ComputedRef<boolean> = computed(() => pending.value !== null);

/** The dialog's answer: Leave (true), or Keep Editing, Escape, the close button or the scrim (false). */
export function answer(leave: boolean): void {
    pending.value?.(leave);
}

function before(visit: Visit): boolean | void {
    if (leaving || visit.method !== 'get' || visit.url.pathname === window.location.pathname || !unsaved()) {
        return;
    }

    void ask().then((leave) => {
        if (!leave) {
            return;
        }

        leaving = true;
        router.visit(visit.url.pathname + visit.url.search + visit.url.hash, { replace: visit.replace, onFinish: () => (leaving = false) });
    });

    return false;
}

function moved(event: Event): void {
    previous = (event as Event & { from: Entry }).from;
    current = navigation?.currentEntry ?? null;
}

/**
 * Back or Forward over unsaved work. It runs before Inertia's own listener (`startLeaveGuard`, before the app starts),
 * so the page is not drawn again: the tab steps back to the page, then asks, and Leave takes the same step again for
 * Inertia.
 */
function popped(event: PopStateEvent): void {
    if (stepping === 'leave') {
        stepping = null;
        // An entry Inertia did not make keeps the page: nothing is left.
        leaving = event.state !== null;

        return;
    }

    if (stepping !== null) {
        event.stopImmediatePropagation();
        const { then } = stepping;
        stepping = null;
        then();

        return;
    }

    // A hash or an entry Inertia did not make: Inertia keeps the page as it is.
    const to = navigation?.currentEntry;

    if (event.state === null || !to || !unsaved()) {
        return;
    }

    // Whichever of the two the Navigation API has moved to by now.
    const from = current?.key === to.key ? previous : current;

    if (!from || from.key === to.key) {
        return;
    }

    event.stopImmediatePropagation();
    const steps = to.index - from.index;
    stepping = {
        then: () =>
            void ask().then((leave) => {
                if (leave) {
                    leaving = true;
                    stepping = 'leave';
                    window.history.go(steps);
                }
            }),
    };
    window.history.go(-steps);
}

/**
 * Listens to Back and Forward, and to where the tab is in its history, from before the first page. A popstate listener
 * runs in the order it was added, so this one must come before Inertia's, which the app adds as it starts.
 */
export function startLeaveGuard(): void {
    current = navigation?.currentEntry ?? null;
    navigation?.addEventListener('currententrychange', moved);
    window.addEventListener('popstate', popped);
}

function unload(event: BeforeUnloadEvent): void {
    if (!leaving && unsaved()) {
        event.preventDefault();
    }
}

function watchFor(dirty: () => boolean): void {
    if (editors.size === 0) {
        // A page's first editor: any Leave before it is over, even one whose page went before Inertia said so.
        leaving = false;
        const stopBefore = router.on('before', ({ detail: { visit } }) => before(visit));
        const stopNavigate = router.on('navigate', () => (leaving = false));
        window.addEventListener('beforeunload', unload);
        stopListening = () => {
            stopBefore();
            stopNavigate();
            window.removeEventListener('beforeunload', unload);
        };
    }

    editors.add(dirty);
}

function stopWatching(dirty: () => boolean): void {
    editors.delete(dirty);

    if (editors.size === 0) {
        stopListening?.();
        stopListening = null;
        stepping = null;
        pending.value?.(false);
    }
}

export type SaveState = 'dirty' | 'clean';

export type Unsaved = {
    /** The save state's `data-state`: dirty while anything is unsaved. */
    state: ComputedRef<SaveState>;
    /** The save state's words: Not saved yet (a new record untouched), Unsaved changes, or No changes. */
    label: ComputedRef<string>;
    /**
     * Before an editor inside the page closes (a sheet's Close or Cancel): true at once when it holds nothing unsaved,
     * otherwise once staff chose Leave.
     */
    confirm: () => Promise<boolean>;
};

/**
 * Guards an editor while its component is mounted. `dirty` says whether it holds unsaved work now: a form's `isDirty`,
 * less anything that may leave without asking (a save under way). `isNew` says whether its record is not saved yet,
 * which the save state says until staff change something. Both are read each time, as a save changes them in place.
 */
export function useUnsaved(dirty: () => boolean, options: { isNew?: () => boolean } = {}): Unsaved {
    // An entry of its own, even for a getter two editors share.
    const editor = (): boolean => dirty();

    onMounted(() => watchFor(editor));
    onBeforeUnmount(() => stopWatching(editor));

    const state = computed<SaveState>(() => (dirty() ? 'dirty' : 'clean'));
    const label = computed(() => (dirty() ? __('Unsaved changes') : options.isNew?.() ? __('Not saved yet') : __('No changes')));

    return {
        state,
        label,
        confirm: () => (dirty() ? ask() : Promise.resolve(true)),
    };
}
