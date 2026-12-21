<script setup lang="ts">
/** One cohort: its size, and a cell per period after it; null for a period not reached yet. */
export type CohortTriangleRow = {
    key: string;
    label: string;
    size: number;
    cells: ({ value: number; share: number } | null)[];
};

/**
 * A cohort triangle: each row a cohort (Members who joined in a month), each
 * column a period after (months since joining), each cell the share still
 * active, on Midfi's cyan sequential ramp. Later cohorts have fewer periods,
 * so the table is a triangle. Ink flips to white on the two darkest steps.
 */
const props = withDefaults(
    defineProps<{
        rows: CohortTriangleRow[];
        /** One per period column. */
        columnLabels: string[];
        cohortLabel: string;
        sizeLabel: string;
        /** A cell's hover text, e.g. "8 of 10 visited". */
        cellTitle: (row: CohortTriangleRow, column: number) => string;
        sizeFormatter?: (size: number) => string;
        shareFormatter?: (share: number) => string;
        /** Upper bounds of the ramp's steps, lightest first; at or over the last is the darkest. */
        thresholds?: number[];
    }>(),
    {
        sizeFormatter: (size: number) => size.toLocaleString(),
        shareFormatter: (share: number) => `${Math.round(share * 100)}%`,
        thresholds: () => [0.05, 0.1, 0.2, 0.3, 0.45, 0.65],
    },
);

function step(share: number): number {
    const index = props.thresholds.findIndex((upper) => share < upper);

    return index === -1 ? props.thresholds.length + 1 : index + 1;
}

function cellStyle(share: number): Record<string, string> {
    const level = step(share);

    return {
        background: `var(--midfi-color-dataviz-cyan-${level})`,
        color: level >= 6 ? 'var(--midfi-color-text-on-brand)' : 'var(--midfi-color-text-navy)',
    };
}
</script>

<template>
    <div class="overflow-x-auto">
        <table class="w-full border-separate border-spacing-[2px] text-xs">
            <thead>
                <tr>
                    <th class="px-2 py-1 text-left text-[11px] font-semibold text-muted-foreground">{{ cohortLabel }}</th>
                    <th class="px-2 py-1 text-right text-[11px] font-semibold text-muted-foreground">{{ sizeLabel }}</th>
                    <th
                        v-for="column in columnLabels"
                        :key="column"
                        class="px-1 py-1 text-center text-[11px] font-semibold whitespace-nowrap text-muted-foreground"
                    >
                        {{ column }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in rows" :key="row.key" :data-cohort="row.key">
                    <th scope="row" class="px-2 py-1.5 text-left font-semibold whitespace-nowrap">{{ row.label }}</th>
                    <td class="px-2 py-1.5 text-right tabular-nums text-muted-foreground">{{ sizeFormatter(row.size) }}</td>
                    <td
                        v-for="(cell, column) in row.cells"
                        :key="column"
                        class="min-w-11 rounded-[4px] px-1 py-1.5 text-center font-semibold tabular-nums"
                        :style="cell ? cellStyle(cell.share) : undefined"
                        :title="cell ? cellTitle(row, column) : undefined"
                    >
                        {{ cell ? shareFormatter(cell.share) : '' }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
