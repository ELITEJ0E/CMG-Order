import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { previousPlace, stepTrail } from '@/lib/back-trail';
import type { BackTrail } from '@/lib/back-trail';

const STORAGE_KEY = 'genie_back_trail';

function load(): BackTrail {
    try {
        const stored = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? '[]');

        return Array.isArray(stored)
            ? stored.filter((place) => typeof place === 'string')
            : [];
    } catch {
        return [];
    }
}

const trail = ref<BackTrail>([]);
let tracking = false;

/**
 * Follow every page shown in this tab (`lib/back-trail.ts`). Kept in
 * session storage, so a reload keeps it and another tab has its own. Call
 * once, before the app starts, so the first page is on the trail too.
 */
export function trackBackTrail(): void {
    if (tracking || typeof window === 'undefined') {
        return;
    }

    tracking = true;
    trail.value = load();
    router.on('navigate', (event) => {
        const { component, url } = event.detail.page;

        // Signing in starts a new trail: Back never leads to the sign-in.
        trail.value = component.startsWith('auth/')
            ? []
            : stepTrail(trail.value, url);

        try {
            sessionStorage.setItem(STORAGE_KEY, JSON.stringify(trail.value));
        } catch {
            // Without storage, the trail lasts until the tab reloads.
        }
    });
}

/** The page the person came from, for the top bar's Back. */
export function useBackTrail() {
    return { previous: computed(() => previousPlace(trail.value)) };
}
