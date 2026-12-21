import { filtersHref } from '@/lib/dashboard-filters';
import { withPreview } from '@/lib/detail-preview';

/**
 * The pages a visit went through in this tab, oldest first, so the top bar's
 * Back returns to the page the person came from (hi-fi v0.1 `.u1-back`,
 * which keeps the same stack). A page is its path and its own query (`id`,
 * `code`): a filter change or a slide-in stays on the same page.
 */
export type BackTrail = string[];

/** How many pages the trail keeps; the oldest drop off. */
export const TRAIL_LENGTH = 30;

/** The page a URL shows, without its filters or its slide-in. */
export function placeOf(url: string): string {
    return filtersHref(withPreview(url, null));
}

/**
 * The trail after a visit to `url`: the same page leaves it as it is, the
 * page before (Back, or the browser's back) steps back to it, and any other
 * page goes on top.
 */
export function stepTrail(trail: BackTrail, url: string): BackTrail {
    const place = placeOf(url);

    if (trail.at(-1) === place) {
        return trail;
    }

    if (trail.at(-2) === place) {
        return trail.slice(0, -1);
    }

    return [...trail, place].slice(-TRAIL_LENGTH);
}

/** The page Back returns to, if this visit came from one. */
export function previousPlace(trail: BackTrail): string | undefined {
    return trail.at(-2);
}
