<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { IconChevronRight } from '@tabler/icons-vue';
import { computed } from 'vue';
import RecordLink from '@/components/list/RecordLink.vue';
import { figureCell, textCell } from '@/exportCells';
import { __, formatNumber } from '@/i18n';
import { openRecord } from '@/records';

/** A ranked row: its name on a bar of its size, the figure it ranks by, and one figure beside it. */
export type RankRow = {
    key: string | number;
    name: string;
    /** The bar behind the name, 0 to 1 of the card's largest. */
    bar: number;
    value: string;
    support: string;
    /** Why the figure beside is missing, on hover (v1.1 `na()`). */
    supportTip?: string;
    /** A square of its colour before the name, the key to a chart beside the table. */
    swatch?: string;
    /** The bar's own colour, where the rows are of kinds a key above tells apart. */
    barColor?: string;
    /** A grey word after the name saying what kind of row it is: "Automation". */
    tag?: string;
    /** The row's figures in words, on hover. */
    tip?: string;
    /** Where the row opens; none for a row that opens nothing. */
    href: string | null;
};

/**
 * A short ranking (CDP hi-fi v1.0 `rankBars`, on the design system's table): No., the name on its size bar, the figure
 * ranked by, one figure beside it, and a chevron on a row that opens. The whole row opens; its name is the link for
 * the keyboard. In the page's Excel export: its rows, with what kind each is where the rows say.
 */
const props = defineProps<{
    rows: RankRow[];
    /** The name, ranked figure and second figure's headers. */
    heads: [string, string, string];
}>();

const opens = computed(() => props.rows.some((row) => row.href !== null));

const tagged = computed(() => props.rows.some((row) => row.tag));

useExportSection(() =>
    props.rows.length === 0
        ? null
        : {
              columns: [__('No.'), props.heads[0], ...(tagged.value ? [__('Type')] : []), props.heads[1], props.heads[2]],
              rows: props.rows.map((row, index) => [
                  figureCell(formatNumber(index + 1)),
                  textCell(row.name),
                  ...(tagged.value ? [textCell(row.tag)] : []),
                  figureCell(row.value),
                  figureCell(row.support),
              ]),
          },
);

function open(row: RankRow, event: MouseEvent): void {
    if (row.href === null || (event.target as HTMLElement).closest('a, button') || window.getSelection()?.toString()) {
        return;
    }

    openRecord(row.href, { title: row.name, opener: (event.currentTarget as HTMLElement).querySelector<HTMLElement>('a[href]') });
}
</script>

<template>
    <div class="data-tbl-wrap rank-tbl-wrap">
        <table class="data-tbl rank-tbl">
            <thead>
                <tr>
                    <th class="rank-tbl-no">{{ __('No.') }}</th>
                    <th>{{ heads[0] }}</th>
                    <th class="r">{{ heads[1] }}</th>
                    <th class="r">{{ heads[2] }}</th>
                    <th v-if="opens" class="rank-tbl-go"><span class="sr-only">{{ __('Open') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(row, index) in rows" :key="row.key" :class="{ 'data-tbl-opens': row.href }" :title="row.tip" @click="open(row, $event)">
                    <td class="rank-tbl-no">{{ formatNumber(index + 1) }}</td>
                    <td>
                        <span class="data-tbl-bln">
                            <span class="data-tbl-bar" :style="{ width: `${Math.max(0, Math.min(1, row.bar)) * 100}%`, background: row.barColor }" aria-hidden="true" />
                            <span class="data-tbl-nm">
                                <i v-if="row.swatch" class="rank-tbl-swatch" :style="{ background: row.swatch }" aria-hidden="true" />
                                <RecordLink v-if="row.href" :href="row.href" :name="row.name">{{ row.name }}</RecordLink>
                                <template v-else>{{ row.name }}</template>
                                <span v-if="row.tag" class="rank-tbl-tag">{{ row.tag }}</span>
                            </span>
                        </span>
                    </td>
                    <td class="r">{{ row.value }}</td>
                    <td class="r">
                        <span v-if="row.supportTip" :title="row.supportTip" :aria-label="row.supportTip">{{ row.support }}</span>
                        <template v-else>{{ row.support }}</template>
                    </td>
                    <td v-if="opens" class="rank-tbl-go"><IconChevronRight v-if="row.href" aria-hidden="true" /></td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
