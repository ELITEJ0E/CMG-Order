import { ref, watch } from 'vue';
import type { Ref } from 'vue';

/**
 * What a page keeps for the browser tab's session (v1.1 `ss()`, `tablefilter.js`'s saved state): read once as the page
 * opens, written on each change. A browser with storage off starts from the page's defaults each time.
 */
export function readSession<T>(key: string): T | null {
    try {
        const raw = window.sessionStorage.getItem(key);

        return raw === null ? null : (JSON.parse(raw) as T);
    } catch {
        return null;
    }
}

export function writeSession(key: string, value: unknown): void {
    try {
        window.sessionStorage.setItem(key, JSON.stringify(value));
    } catch {
        // Storage may be off or full: the page still works, it just forgets.
    }
}

/** A choice of `values` kept for the session, `fallback` until one is made (a card's tab, Segment Performance). */
export function useSessionChoice<T extends string>(key: string, values: readonly T[], fallback: T): Ref<T> {
    const kept = readSession<string>(key);
    const choice = ref((values as readonly string[]).includes(kept ?? '') ? kept : fallback) as Ref<T>;

    watch(choice, (value) => writeSession(key, value));

    return choice;
}
