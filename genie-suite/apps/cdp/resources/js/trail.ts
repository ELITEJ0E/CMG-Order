import { router } from '@inertiajs/vue3';
import { shallowRef } from 'vue';
import { embedded } from '@/records';

/**
 * The pages this tab has been through (CDP hi-fi v1.0 `shell.js` `trail`, `ensureBack`), so a page's Back goes to the
 * page the reader came from, as it was, named by its title. A page is its path: a filter, a reload or a record open
 * over it changes the step's address, not the trail. Coming back to the page before ends the step after it, so Back
 * after Back walks back through the pages. A save that lands on the page it began from (an edit form back to its
 * record) is coming back too, so Back from the record skips the form.
 *
 * Kept in the tab's sessionStorage, so it lasts a reload and a new tab starts its own. A record page in a slide-in's
 * frame is not a step: the page around it is.
 */
export type TrailStep = { url: string; title: string };

const KEY = 'cdp-trail';
/** The steps kept: enough to walk back through a session. */
const KEPT = 30;

const steps = shallowRef<TrailStep[]>([]);

function parse(url: string): URL {
    return new URL(url, window.location.origin);
}

/** The page's address as a step: less the record open over it. */
function stepUrl(url: string): string {
    const parsed = parse(url);
    parsed.searchParams.delete('preview');

    return parsed.pathname + parsed.search;
}

const pathOf = (url: string): string => parse(url).pathname;

function load(): TrailStep[] {
    try {
        const saved: unknown = JSON.parse(window.sessionStorage.getItem(KEY) ?? '[]');

        return Array.isArray(saved) ? saved.filter((step): step is TrailStep => typeof step?.url === 'string' && typeof step?.title === 'string') : [];
    } catch {
        return [];
    }
}

function keep(next: TrailStep[]): void {
    steps.value = next.slice(-KEPT);

    try {
        window.sessionStorage.setItem(KEY, JSON.stringify(steps.value));
    } catch {
        // Without storage, the trail lasts as long as the page.
    }
}

/** A page opened: the same page again, the page before it, or a new one. */
export function step(url: string): void {
    const here = stepUrl(url);
    const path = pathOf(here);
    const next = [...steps.value];
    const last = next.length - 1;

    if (last >= 0 && pathOf(next[last].url) === path) {
        next[last] = { ...next[last], url: here };
    } else if (last >= 1 && pathOf(next[last - 1].url) === path) {
        next.pop();
        next[last - 1] = { ...next[last - 1], url: here };
    } else {
        next.push({ url: here, title: '' });
    }

    keep(next);
}

/** Names the page open now by its title, for the Back of the page after it. */
export function nameStep(url: string, title: string): void {
    const last = steps.value.length - 1;

    if (last < 0 || pathOf(steps.value[last].url) !== pathOf(url) || steps.value[last].title === title) {
        return;
    }

    const next = [...steps.value];
    next[last] = { ...next[last], title };
    keep(next);
}

/** The page the reader came to this one from, or null when it was opened cold. */
export function previousStep(url: string): TrailStep | null {
    const all = steps.value;
    const last = all.length - 1;

    return last >= 1 && pathOf(all[last].url) === pathOf(url) ? all[last - 1] : null;
}

/** Follows the tab's visits from the first page; a record page in a slide-in's frame leaves the trail to the page around it. */
export function startTrail(): void {
    if (embedded || typeof window === 'undefined') {
        return;
    }

    steps.value = load();
    step(window.location.pathname + window.location.search);
    router.on('navigate', (event) => step(event.detail.page.url));
}
