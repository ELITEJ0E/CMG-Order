import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { withPreview } from '@/lib/detail-preview';
import type { DetailTarget } from '@/lib/detail-preview';
import type { DetailPreview } from '@/types/detail';

/**
 * Opening and closing a slide-in is a visit to the same page with `preview`
 * changed, for that prop alone: the page under it keeps its state and scroll.
 */
export const PREVIEW_VISIT: {
    only: string[];
    preserveState: boolean;
    preserveScroll: boolean;
} = {
    only: ['preview'],
    preserveState: true,
    preserveScroll: true,
};

/**
 * The names rows have shown beside their preview links, by `kind:key`, so a
 * preview opening from a row titles itself at once while its figures load.
 * Kept in the browser only: a server render never opens one from a click.
 */
const names = new Map<string, string>();

function nameKey(target: DetailTarget): string {
    return `${target.kind}:${target.key}`;
}

/** The name a row showed for `target`, if one has linked to it. */
export function previewName(target: DetailTarget): string | undefined {
    return names.get(nameKey(target));
}

/** The open detail slide-in, and how rows open and close one. */
export function useDetailPreview() {
    const page = usePage<{ preview?: DetailPreview | null }>();

    const preview = computed(() => page.props.preview ?? null);

    /**
     * This page with `target`'s slide-in open, for a row's link; `name` is
     * the outlet's or item's name as the row shows it.
     */
    function previewHref(target: DetailTarget, name: string): string {
        if (typeof window !== 'undefined') {
            names.set(nameKey(target), name);
        }

        return withPreview(page.url, target);
    }

    function close() {
        router.get(withPreview(page.url, null), {}, PREVIEW_VISIT);
    }

    return { preview, previewHref, close };
}
