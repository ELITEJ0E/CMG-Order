<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { changeCell, numberCell, textCell } from '@genie/ui/lib/page-export';
import DeltaCell from '@/components/dashboard/DeltaCell.vue';
import { __ } from '@/i18n';
import type { DeltaCellValue } from '@/types/dashboard-viz';

/**
 * A measure card's head (hi-fi v0.1 `.m1-trend`): the period's figure, then
 * its change, or a line saying what it is set against. In the Excel export
 * it is the card's first row: the measure, its figure, then the change.
 */
const props = defineProps<{
    /** The measure, naming the figure's row in the export. */
    label: string;
    value: number | null | undefined;
    /** The figure as the card prints it. */
    figure: string;
    change?: DeltaCellValue;
    /** In place of a change: what the figure is set against. */
    against?: string;
}>();

useExportSection(() => {
    const changed = Boolean(props.change?.value);

    return {
        columns: [
            '',
            '',
            ...(changed ? [__('Change')] : props.against ? [''] : []),
        ],
        rows: [
            [
                { value: props.label, bold: true },
                numberCell(props.value, props.figure),
                ...(changed
                    ? [changeCell(props.change!)]
                    : props.against
                      ? [textCell(props.against)]
                      : []),
            ],
        ],
    };
});
</script>

<template>
    <div class="measure-head">
        <span class="measure-fig">{{ figure }}</span>
        <DeltaCell v-if="change?.value" v-bind="change" />
        <span v-else-if="against" class="measure-against">{{ against }}</span>
    </div>
</template>
