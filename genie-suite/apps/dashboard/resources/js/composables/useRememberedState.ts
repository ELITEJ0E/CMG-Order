import { useRemember } from '@inertiajs/vue3';
import { reactive } from 'vue';

/**
 * View state that survives Back and Forward, such as a table's tab and columns.
 * Inertia's useRemember wraps a plain object in a Ref and only hands back a
 * reactive object for a reactive one, so the initial state goes in reactive.
 */
export function useRememberedState<T extends object>(
    initial: T,
    key: string,
): T {
    return useRemember(reactive(initial) as T, key) as T;
}
