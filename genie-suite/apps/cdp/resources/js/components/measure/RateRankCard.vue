<script setup lang="ts" generic="Tab extends string">
import { useExportSection } from '@genie/ui/lib/page-export';
import { IconArrowDown, IconChevronDown } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import { changeOf } from '@/change';
import type { Better } from '@/change';
import ChangePill from '@/components/page/ChangePill.vue';
import Panel from '@/components/page/Panel.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { changeCellOf, figureCell, textCell } from '@/exportCells';
import { __, formatNumber, formatShare } from '@/i18n';

/** A part ranked by its rate: what the rate is over (`base`) and the part of it (`part`), now and in the period before. */
export type RateRankRow = {
    key: string;
    name: string;
    base: number;
    part: number;
    /** The period before's rate; null with no comparison, or a part with nothing then. */
    previous: number | null;
};

/**
 * A rate ranked by outlet or by channel (CDP hi-fi v1.0 `acquisition-funnel.html`'s ranking card, `recency-detail.html`'s
 * Where Members Slip; v1.2's Outlet Ranking form): No., the name, what the rate is over, the part of it, This Period,
 * Previous Period and the change in points, one ranked list, the highest rate first. A tab with `open` rows (outlets)
 * shows six then Show All; the others (channels) list every row, a soft bar behind the name scaled to the top rate.
 * In the page's Excel export: every row of the tab shown, in its order, those past Show All too.
 */
const props = withDefaults(
    defineProps<{
        title: string;
        tooltip?: string;
        tabs: { value: Tab; label: string; column: string; open?: boolean; noun: string }[];
        /** The base's and the part's headers: "Orders", "Member Orders". */
        heads: [string, string];
        rows: RateRankRow[];
        compared: boolean;
        better?: Better;
        /** The comparison's column: the period's (`comparisonColumnName`); "Previous Period" without one. */
        previousColumn?: string;
    }>(),
    { tooltip: undefined, better: 'higher', previousColumn: undefined },
);

const tab = defineModel<Tab>('tab', { required: true });

const SHOWN = 6;

const current = computed(() => props.tabs.find((option) => option.value === tab.value) ?? props.tabs[0]);
const rateOf = (row: RateRankRow): number | null => (row.base === 0 ? null : row.part / row.base);

const ranked = computed(() =>
    [...props.rows]
        .map((row) => ({ ...row, rate: rateOf(row) }))
        .sort((a, b) => (b.rate ?? -1) - (a.rate ?? -1) || b.base - a.base || a.name.localeCompare(b.name)),
);
const top = computed(() => Math.max(0, ...ranked.value.map((row) => row.rate ?? 0)) || 1);

const showsAll = ref(false);
watch(tab, () => (showsAll.value = false));
const collapsible = computed(() => current.value.open === true && ranked.value.length > SHOWN);
const shown = computed(() => (collapsible.value && !showsAll.value ? ranked.value.slice(0, SHOWN) : ranked.value));

const columns = computed(() => [props.heads[0], props.heads[1], __('This Period'), ...(props.compared ? [props.previousColumn ?? __('Previous Period'), __('Change')] : [])]);
useExportSection(() =>
    ranked.value.length === 0
        ? null
        : {
              columns: [__('No.'), current.value.column, ...columns.value],
              rows: ranked.value.map((row, index) => [
                  figureCell(formatNumber(index + 1)),
                  textCell(row.name),
                  figureCell(formatNumber(row.base)),
                  figureCell(formatNumber(row.part)),
                  figureCell(row.rate === null ? null : formatShare(row.rate)),
                  ...(props.compared
                      ? [figureCell(row.previous === null ? null : formatShare(row.previous)), changeCellOf(changeOf(row.rate, row.previous, { rate: true, better: props.better }))]
                      : []),
              ]),
          },
);

/** The prototype's widths: No. 48, the counts 130, This Period 120, Previous Period 150, Change 110. */
const WIDTHS = [130, 130, 120, 150, 110];
</script>

<template>
    <Panel :title="title" :tooltip="tooltip" data-test="rate-rank">
        <template v-if="tabs.length > 1" #actions>
            <SegmentedSwitch v-model="tab" :options="tabs" :aria-label="__('Rank by')" />
        </template>

        <p v-if="ranked.length === 0" class="data-tbl-empty" data-test="rate-rank-empty">
            {{ __('No :things in the chosen dates.', { things: current.noun.toLocaleLowerCase() }) }}
        </p>
        <template v-else>
            <div class="data-tbl-wrap rate-rank" tabindex="0" :aria-label="title">
                <table class="data-tbl" :style="{ minWidth: `${48 + 220 + WIDTHS.slice(0, columns.length).reduce((sum, width) => sum + width, 0)}px` }">
                    <colgroup>
                        <col style="width: 48px" />
                        <col />
                        <col v-for="(col, index) in columns" :key="col" :style="{ width: `${WIDTHS[index]}px` }" />
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col" class="rank-tbl-no">{{ __('No.') }}</th>
                            <th scope="col">{{ current.column }}</th>
                            <th v-for="(col, index) in columns" :key="col" scope="col" class="r" :aria-sort="index === 2 ? 'descending' : undefined">
                                {{ col }}<IconArrowDown v-if="index === 2" class="rate-rank-sorted" :size="12" aria-hidden="true" />
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, index) in shown" :key="row.key" :data-test="`rank-${row.key}`">
                            <td class="rank-tbl-no">{{ formatNumber(index + 1) }}</td>
                            <td>
                                <span v-if="!current.open" class="data-tbl-bln">
                                    <span class="data-tbl-bar" :style="{ width: `${Math.max(2, ((row.rate ?? 0) / top) * 100)}%` }" aria-hidden="true" />
                                    <span class="data-tbl-nm">{{ row.name }}</span>
                                </span>
                                <span v-else class="data-tbl-nm">{{ row.name }}</span>
                            </td>
                            <td class="r">{{ formatNumber(row.base) }}</td>
                            <td class="r">{{ formatNumber(row.part) }}</td>
                            <td class="r"><b>{{ row.rate === null ? '' : formatShare(row.rate) }}</b></td>
                            <template v-if="compared">
                                <td class="r">{{ row.previous === null ? '' : formatShare(row.previous) }}</td>
                                <td class="r">
                                    <ChangePill v-if="changeOf(row.rate, row.previous, { rate: true, better })" :change="changeOf(row.rate, row.previous, { rate: true, better })!" />
                                </td>
                            </template>
                        </tr>
                    </tbody>
                </table>
            </div>
            <button v-if="collapsible" type="button" class="data-tbl-showall" :aria-expanded="showsAll" data-test="rate-rank-show-all" @click="showsAll = !showsAll">
                {{ showsAll ? __('Show Fewer') : __('Show All :count :things', { count: formatNumber(ranked.length), things: current.noun }) }}
                <IconChevronDown aria-hidden="true" />
            </button>
        </template>
    </Panel>
</template>
