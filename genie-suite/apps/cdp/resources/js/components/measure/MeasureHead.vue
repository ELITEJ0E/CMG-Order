<script setup lang="ts">
import { changeCell, printedCell, textCell, useExportSection } from '@genie/ui/lib/page-export';
import { computed } from 'vue';
import type { Change } from '@/change';
import ChangePill from '@/components/page/ChangePill.vue';
import { __ } from '@/i18n';

/**
 * A measure card's head (the design system's: the Dashboard's `components/measure/MeasureHead.vue`, without its
 * CDP hi-fi v1.0 `shell.js` `.tp-fig`): the period's figure, its change against the period before, and
 * what it is set against ("vs prev 28 days"). No change against nothing, as the KPI cards (prototype v1.1
 * `cards-campaigns.js` `can`): what it is set against shows only beside a change, the note in their place.
 */
const props = defineProps<{
    /** The figure as printed: "1,204", "RM 4.12". */
    figure: string;
    change: Change | null;
    /** Beside the change: "vs prev 28 days". */
    against?: string;
    /** In the change's place when there is none: "in the chosen dates". */
    note?: string;
}>();

const caption = computed(() => (props.change ? props.against : props.note));

/** The head in the Excel export: the figure, its change and what that is against, a row of its card's sheet. */
useExportSection(() => ({
    columns: [__('Figure'), __('Change'), ''],
    rows: [[printedCell(props.figure), props.change ? changeCell({ value: props.change.text, direction: props.change.direction }) : textCell(null), textCell(caption.value)]],
}));
</script>

<template>
    <div class="measure-head" data-test="measure-head">
        <span class="measure-fig">{{ figure }}</span>
        <ChangePill v-if="change" :change="change" />
        <span v-if="caption" class="measure-against" data-test="measure-against">{{ caption }}</span>
    </div>
</template>
