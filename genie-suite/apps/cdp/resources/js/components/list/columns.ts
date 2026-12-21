import type { Ref } from 'vue';
import { ref, watch } from 'vue';

export type ShownColumnsOptions = {
    /** The keys Edit Columns offers: a stored choice keeps only these. */
    known: string[];
    /** What the list shows before staff choose, and when nothing can be read. */
    defaults: string[];
    /** Keys a list has since renamed, old to new, so a choice stored under the old name still reads. */
    renamed?: Record<string, string>;
    /** The columns to show this once instead of the stored choice (a view's), leaving that choice as it was. */
    initial?: string[] | null;
};

/** The columns stored under `key`, or the defaults when nothing can be read: what a list goes back to when a view is cleared. */
export function storedColumns(key: string, { known, defaults, renamed = {} }: Omit<ShownColumnsOptions, 'initial'>): string[] {
    try {
        const keys: unknown = JSON.parse(window.localStorage.getItem(key) ?? 'null');

        if (Array.isArray(keys)) {
            return keys
                .filter((one): one is string => typeof one === 'string')
                .map((one) => renamed[one] ?? one)
                .filter((one) => known.includes(one));
        }
    } catch {
        // Blocked or unreadable: the defaults.
    }

    return [...defaults];
}

/**
 * The columns a list shows beside the one it always shows, as Edit Columns leaves them, kept per browser under `key`:
 * the one way a list keeps its chosen columns. The always-shown column means the table is never empty, so Edit Columns'
 * own Reset to Default is the only way back. Storage can be blocked, so the defaults stand in, and a choice that cannot
 * be kept lasts while the page is open. A view's columns (`initial`) are shown this once and are not stored, until
 * staff change them.
 */
export function useShownColumns(key: string, { known, defaults, renamed = {}, initial = null }: ShownColumnsOptions): Ref<string[]> {
    const shown = ref<string[]>(initial ? [...initial] : storedColumns(key, { known, defaults, renamed }));

    watch(shown, (keys) => {
        try {
            window.localStorage.setItem(key, JSON.stringify(keys));
        } catch {
            // Not kept; the choice lasts while the page is open.
        }
    });

    return shown;
}
