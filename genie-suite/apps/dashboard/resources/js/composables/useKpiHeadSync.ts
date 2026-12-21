import { nextTick, onBeforeUnmount, onMounted, watch } from 'vue';
import type { Ref, WatchSource } from 'vue';

/**
 * Midfi `kpiHeadSync()` — measure natural `.midfi-khead` heights, then set
 * `--khead-min` on the group so every card in the row shares one header height
 * without reserving two lines when nothing wraps.
 */
export function useKpiHeadSync(
    groupRef: Ref<HTMLElement | null>,
    deps: WatchSource[] = [],
) {
    let frame = 0;
    let observer: ResizeObserver | null = null;

    function sync() {
        const group = groupRef.value;

        if (!group) {
            return;
        }

        const heads = group.querySelectorAll<HTMLElement>(
            '[data-kpi-card] .midfi-khead',
        );

        if (heads.length === 0) {
            group.style.removeProperty('--khead-min');

            return;
        }

        group.style.setProperty('--khead-min', '0px');

        let max = 0;
        heads.forEach((head) => {
            max = Math.max(max, Math.ceil(head.getBoundingClientRect().height));
        });

        if (max > 0) {
            group.style.setProperty('--khead-min', `${max}px`);
        } else {
            group.style.removeProperty('--khead-min');
        }
    }

    function scheduleSync() {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(() => {
            void nextTick(sync);
        });
    }

    onMounted(() => {
        scheduleSync();
        const group = groupRef.value;

        if (!group || typeof ResizeObserver === 'undefined') {
            return;
        }

        observer = new ResizeObserver(scheduleSync);
        observer.observe(group);
    });

    if (deps.length > 0) {
        watch(deps, scheduleSync, { flush: 'post' });
    }

    onBeforeUnmount(() => {
        cancelAnimationFrame(frame);
        observer?.disconnect();
        observer = null;
    });

    return { syncKpiHeads: scheduleSync };
}
