<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { IconChevronDown } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import Panel from '@/components/page/Panel.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { figures, formatPoints, formatUplift, upliftOf, UNITS } from '@/contribution';
import { figureCell, textCell } from '@/exportCells';
import { __, formatNumber, formatShare } from '@/i18n';
import type { OrderSplit } from '@/types/cdp';

/** A part of the orders (an order channel, order type or outlet) in the chosen dates and the period before. */
export type ContributionPartsRow = { key: string; name: string; now: OrderSplit; before: OrderSplit | null };

type View = 'sales' | 'aov';
type Column = 'share' | 'guestSales' | 'memberAov' | 'guestAov' | 'uplift' | 'change';

/**
 * A Member Contribution card by one part (CDP hi-fi v1.0 `contribution.html`: Order Channels, Order Types, Outlets),
 * with a Sales and an AOV view.
 *
 * - Sales: one two-tone bar behind the name, as long as the part's Gross Sales, Members' share first, then guests';
 *   then Member Share, Guest Sales (the pool to convert) and the change in Member Share, in points. A key above.
 * - AOV: no bar (an average has no size), then Member AOV, Guest AOV, Uplift (red below zero, the one exception
 *   colour) and the change in Uplift, in points. A part with no Member orders shows a dash.
 *
 * A fixed set (`open` off) lists every part, numbered, the biggest first in both views. An open set (outlets) ranks
 * the weakest first (lowest Member Share, or lowest Uplift), so its first row is the one to work on; each column sorts,
 * six rows show, then Show All. Change is plain text and goes when nothing is compared. In the page's Excel export:
 * the view shown (its switch says which), every row in its order, those past Show All too.
 */
const props = withDefaults(
    defineProps<{
        title: string;
        /** The name column's header: "Order Channel". */
        column: string;
        /** What the rows are, for Show All and the empty line: "Outlets". */
        noun: string;
        rows: ContributionPartsRow[];
        compared: boolean;
        open?: boolean;
    }>(),
    { open: false },
);

const SHOWN = 6;

const view = ref<View>('sales');
const views = computed(() => [
    { value: 'sales' as const, label: __('Sales') },
    { value: 'aov' as const, label: __('AOV') },
]);

const all = figures();
const share = (split: OrderSplit): number | null => all.share.of(split);
const money = UNITS.money.format;

function changeOf(row: ContributionPartsRow): number | null {
    if (!row.before) {
        return null;
    }

    const now = view.value === 'aov' ? upliftOf(row.now) : share(row.now);
    const was = view.value === 'aov' ? upliftOf(row.before) : share(row.before);

    return now === null || was === null ? null : now - was;
}

function valueOf(row: ContributionPartsRow, by: Column): number | null {
    switch (by) {
        case 'share':
            return share(row.now);
        case 'guestSales':
            return all.guestSales.of(row.now);
        case 'memberAov':
            return all.memberAov.of(row.now);
        case 'guestAov':
            return all.guestAov.of(row.now);
        case 'uplift':
            return upliftOf(row.now);
        case 'change':
            return changeOf(row);
    }
}

const columns = computed<{ key: Column; label: string }[]>(() => [
    ...(view.value === 'aov'
        ? [
              { key: 'memberAov' as const, label: __('Member AOV') },
              { key: 'guestAov' as const, label: __('Guest AOV') },
              { key: 'uplift' as const, label: __('Uplift') },
          ]
        : [
              { key: 'share' as const, label: __('Member Share') },
              { key: 'guestSales' as const, label: __('Guest Sales') },
          ]),
    ...(props.compared ? [{ key: 'change' as const, label: __('Change') }] : []),
]);

/** The open set's order: the weakest first, by Member Share or by Uplift, until a column is picked. */
const picked = ref<{ by: Column; descending: boolean } | null>(null);
watch(view, () => (picked.value = null));
const sort = computed(() => picked.value ?? { by: view.value === 'aov' ? ('uplift' as const) : ('share' as const), descending: false });

function flip(by: Column): void {
    picked.value = { by, descending: sort.value.by === by ? !sort.value.descending : false };
}

const biggestFirst = (a: ContributionPartsRow, b: ContributionPartsRow): number => b.now.sales - a.now.sales || a.name.localeCompare(b.name);

const sorted = computed(() => {
    if (!props.open) {
        return [...props.rows].sort(biggestFirst);
    }

    const { by, descending } = sort.value;

    return [...props.rows].sort((a, b) => {
        const x = valueOf(a, by);
        const y = valueOf(b, by);

        // A row with nothing to sort by goes last either way.
        if (x === null || y === null) {
            return x === y ? biggestFirst(a, b) : x === null ? 1 : -1;
        }

        return (descending ? y - x : x - y) || biggestFirst(a, b);
    });
});

const top = computed(() => Math.max(0, ...props.rows.map((row) => row.now.sales)) || 1);

const showsAll = ref(false);
const collapsible = computed(() => props.open && props.rows.length > SHOWN);

/** Members' share of the bar, then a 2px gap, then guests' (`contribution.html` `twoTone`). */
function twoTone(split: OrderSplit): string {
    const part = share(split) ?? 0;

    if (part <= 0) {
        return 'var(--contrib-guest)';
    }

    if (part >= 1) {
        return 'var(--contrib-member)';
    }

    const at = `${(part * 100).toFixed(2)}%`;

    return `linear-gradient(90deg, var(--contrib-member) 0 ${at}, var(--card-bg) ${at} calc(${at} + 2px), var(--contrib-guest) calc(${at} + 2px) 100%)`;
}

function splitTip(split: OrderSplit): string {
    const part = share(split) ?? 0;

    return __('Member Sales: :member (:memberShare), Guest Sales: :guest (:guestShare)', {
        member: money(split.memberSales),
        memberShare: formatShare(part),
        guest: money(all.guestSales.of(split) ?? 0),
        guestShare: formatShare(split.sales === 0 ? 0 : 1 - part),
    });
}

function ordersTip(split: OrderSplit): string {
    return __('Member Orders: :member, Guest Orders: :guest', { member: formatNumber(split.memberOrders), guest: formatNumber(split.orders - split.memberOrders) });
}

function cell(row: ContributionPartsRow, by: Column): string {
    const value = valueOf(row, by);

    if (value === null) {
        return '—';
    }

    switch (by) {
        case 'share':
            return formatShare(value);
        case 'uplift':
            return formatUplift(value);
        case 'change':
            return formatPoints(value, 0);
        default:
            return money(value);
    }
}

function arrow(by: Column): string {
    return sort.value.by !== by ? '↕' : sort.value.descending ? '↓' : '↑';
}

useExportSection(() =>
    props.rows.length === 0
        ? null
        : {
              columns: [...(props.open ? [] : [__('No.')]), props.column, ...columns.value.map((col) => col.label)],
              rows: sorted.value.map((row, index) => [
                  ...(props.open ? [] : [figureCell(formatNumber(index + 1))]),
                  textCell(row.name),
                  ...columns.value.map((col) => figureCell(cell(row, col.key))),
              ]),
          },
);

/**
 * An open set's widths (`.cp-ot`): the name a third, each figure 132, Change 104. A fixed set's figures take what they
 * need (`.cp-rb`, `w3:'auto'`), so a half-width card keeps every column; either scrolls sideways below 480px.
 */
const minWidth = computed(() => (props.open ? 200 + columns.value.reduce((sum, col) => sum + (col.key === 'change' ? 104 : 132), 0) : 480));
</script>

<template>
    <Panel :title="title" data-test="contribution-parts">
        <template #actions>
            <SegmentedSwitch v-model="view" :options="views" :aria-label="__(':title view', { title })" />
        </template>

        <p v-if="rows.length === 0" class="data-tbl-empty" data-test="parts-empty">{{ __('No orders in the chosen dates.') }}</p>
        <template v-else>
            <div v-if="view === 'sales'" class="contrib-key" aria-hidden="true">
                <span><i class="contrib-key-member" />{{ __('Member Sales') }}</span>
                <span><i class="contrib-key-guest" />{{ __('Guest Sales') }}</span>
            </div>
            <div class="data-tbl-wrap contrib-parts" :class="{ 'is-open': showsAll || !collapsible, 'contrib-parts--fixed': !open }" tabindex="0" :aria-label="title">
                <table class="data-tbl" :style="{ minWidth: `${minWidth}px` }">
                    <colgroup v-if="open">
                        <col style="width: 34%" />
                        <col v-for="col in columns" :key="col.key" :style="{ width: `${col.key === 'change' ? 104 : 132}px` }" />
                    </colgroup>
                    <thead>
                        <tr>
                            <th v-if="!open" scope="col" class="rank-tbl-no">{{ __('No.') }}</th>
                            <th scope="col">{{ column }}</th>
                            <th
                                v-for="col in columns"
                                :key="col.key"
                                scope="col"
                                class="r"
                                :aria-sort="open && sort.by === col.key ? (sort.descending ? 'descending' : 'ascending') : undefined"
                            >
                                <button v-if="open" type="button" class="data-tbl-sort" :class="{ 'is-sorted': sort.by === col.key }" :data-test="`sort-${col.key}`" @click="flip(col.key)">
                                    {{ col.label }}
                                    <span class="data-tbl-arrow" aria-hidden="true">{{ arrow(col.key) }}</span>
                                </button>
                                <span v-else>{{ col.label }}</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, index) in sorted" :key="row.key" :class="{ 'data-tbl-more': collapsible && index >= SHOWN }" :data-test="`part-${row.key}`">
                            <td v-if="!open" class="rank-tbl-no">{{ formatNumber(index + 1) }}</td>
                            <td>
                                <span v-if="view === 'sales'" class="data-tbl-bln" :title="splitTip(row.now)">
                                    <span class="data-tbl-bar" :style="{ width: `${Math.max(2, (row.now.sales / top) * 100)}%`, background: twoTone(row.now) }" aria-hidden="true" />
                                    <span class="data-tbl-nm">{{ row.name }}</span>
                                </span>
                                <span v-else class="data-tbl-nm" :title="row.now.memberOrders ? ordersTip(row.now) : undefined">{{ row.name }}</span>
                            </td>
                            <td
                                v-for="col in columns"
                                :key="col.key"
                                class="r"
                                :class="{
                                    'contrib-quiet': col.key === 'change' || valueOf(row, col.key) === null,
                                    'contrib-neg': col.key === 'uplift' && (valueOf(row, col.key) ?? 0) < 0,
                                }"
                                :title="valueOf(row, col.key) === null && col.key !== 'change' ? __('No Member orders') : undefined"
                            >
                                {{ cell(row, col.key) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <button v-if="collapsible" type="button" class="data-tbl-showall" :aria-expanded="showsAll" data-test="parts-show-all" @click="showsAll = !showsAll">
                {{ showsAll ? __('Show Fewer') : __('Show All :count :things', { count: formatNumber(rows.length), things: noun }) }}
                <IconChevronDown aria-hidden="true" />
            </button>
        </template>
    </Panel>
</template>
