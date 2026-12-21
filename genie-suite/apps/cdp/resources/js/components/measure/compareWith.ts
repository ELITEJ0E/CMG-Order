import { ref } from 'vue';
import type { Ref } from 'vue';
import { isPeriodCompare } from '@/periodScope';
import { compareColor, keepSlots } from '@/trend';

/**
 * The page's address with the records picked (Compare campaigns, Compare vouchers) in `with`, the rest kept: the
 * period's `compare` (Previous Year, a custom range) stays, and an older link's picks in `compare` give way to these.
 */
export function picksUrl(keys: (string | number)[], href: string = window.location.href): string {
    const url = new URL(href, 'http://cdp.invalid');
    const compare = url.searchParams.get('compare');

    if (compare !== null && !isPeriodCompare(compare)) {
        url.searchParams.delete('compare');
    }

    if (keys.length === 0) {
        url.searchParams.delete('with');
    } else {
        url.searchParams.set('with', keys.join(','));
    }

    return url.pathname + url.search;
}

/**
 * A measure page's Compare with (prototype v1.1 `shell.js` `trendPage`): the figures ticked, every one at once if
 * wanted, and the records picked (Compare campaigns, Compare vouchers: four at most, `ComparePicker`'s own limit, as
 * v1.1's `room`), in the order ticked or picked. Both share the colour slots, and each keeps its colour while it stays
 * on, so taking one off never repaints the rest.
 */
export function useCompareWith<K extends string, P extends string | number = string>(picked: P[] = []) {
    const ticked = ref<K[]>([]) as Ref<K[]>;
    const picks = ref<P[]>(picked) as Ref<P[]>;

    const slotKeys = (): string[] => [...ticked.value.map((key) => `figure:${key}`), ...picks.value.map((key) => `record:${key}`)];
    const slots = ref<Record<string, number>>(keepSlots({}, slotKeys()));

    function tick(keys: K[]): void {
        ticked.value = keys;
        slots.value = keepSlots(slots.value, slotKeys());
    }

    function pick(keys: P[]): void {
        picks.value = keys;
        slots.value = keepSlots(slots.value, slotKeys());
    }

    return {
        ticked,
        picks,
        tick,
        pick,
        figureColor: (key: K): string => compareColor(slots.value[`figure:${key}`]),
        recordColor: (key: P): string => compareColor(slots.value[`record:${key}`]),
    };
}
