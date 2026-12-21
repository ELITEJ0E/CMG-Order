<script setup lang="ts" generic="T extends string">
import { textCell, useExportSection } from '@genie/ui/lib/page-export';

/**
 * A switch between a card's views (hi-fi v0.1 spec, Switches): a segmented
 * control of words at the right of the card's title row. Underline tabs are
 * kept for separate sections. The Dashboard's SegmentedSwitch, copied (the CDP builds its own components).
 * In the page's Excel export its card's sheet says which view it shows: the switch's name, then the view.
 */
const model = defineModel<T>({ required: true });

const props = defineProps<{
    options: { value: T; label: string }[];
    /** What the switch chooses, such as the card's title. */
    ariaLabel: string;
}>();

useExportSection(() => {
    const chosen = props.options.find((option) => option.value === model.value);

    return chosen ? { columns: [props.ariaLabel], rows: [[textCell(chosen.label)]] } : null;
});
</script>

<template>
    <div class="seg-switch" role="group" :aria-label="ariaLabel">
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            :aria-pressed="model === option.value"
            @click="model = option.value"
        >
            {{ option.label }}
        </button>
    </div>
</template>
