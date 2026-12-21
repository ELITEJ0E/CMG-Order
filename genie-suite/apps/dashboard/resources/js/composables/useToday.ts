import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { ComputedRef } from 'vue';

/**
 * Today's business date (YYYY-MM-DD), on a dashboard page whose figures run to
 * the last Sync: today is still trading, so the point it falls in reads so
 * far. Null on a page whose figures cover Closed Days only, or off a
 * dashboard page.
 */
export function useToday(): ComputedRef<string | null> {
    const page = usePage();

    return computed(() => {
        const today = page.props?.today;

        return typeof today === 'string' ? today : null;
    });
}
