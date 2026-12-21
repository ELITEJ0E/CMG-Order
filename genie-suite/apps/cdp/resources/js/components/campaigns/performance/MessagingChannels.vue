<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { computed, ref } from 'vue';
import TipLabel from '@/components/page/TipLabel.vue';
import { figureCell, textCell } from '@/exportCells';
import { __, formatMoney, formatNumber, formatShare } from '@/i18n';
import { sendChannelLabel } from '@/messaging';
import type { CampaignChannelRow } from '@/types/cdp';

/**
 * Messaging Channels' table (CDP prototype v1.1 `campaign-performance.html` `cperf.channels`): the Campaign sends by
 * channel, each Member on the channel that reached them first. Rows start in the channels' order; each figure column
 * sorts as the kit's tables do (largest first on the first click, then the other way), a channel it did not use last
 * either way. Push costs nothing, so its Cost per Order reads "Free" and sorts as nothing spent. In the page's Excel
 * export: the table, in its order.
 */
const props = defineProps<{
    channels: CampaignChannelRow[];
}>();

type Column = 'messaged' | 'sent' | 'rate' | 'costPerOrder' | 'optOuts';

const dash = '—';
const money = (sen: number): string => formatMoney(sen, 'MYR');

const rows = computed(() =>
    props.channels.map((row, order) => {
        const used = row.messaged > 0;
        const costPerOrder = row.channel === 'push' ? 0 : used && row.ordered > 0 ? Math.round(row.messaging / row.ordered) : null;

        return {
            key: row.channel,
            order,
            name: sendChannelLabel(row.channel),
            values: {
                messaged: used ? row.messaged : null,
                sent: used ? row.sent : null,
                rate: used ? row.rate : null,
                costPerOrder,
                optOuts: used ? row.optOuts : null,
            } satisfies Record<Column, number | null>,
            shown: {
                messaged: used ? formatNumber(row.messaged) : dash,
                sent: used ? formatNumber(row.sent) : dash,
                rate: used && row.rate !== null ? formatShare(row.rate) : dash,
                costPerOrder: row.channel === 'push' ? __('Free') : costPerOrder === null ? dash : money(costPerOrder),
                optOuts: used ? formatNumber(row.optOuts) : dash,
            } satisfies Record<Column, string>,
        };
    }),
);

const columns = computed<{ key: Column; label: string; tip?: string }[]>(() => [
    { key: 'messaged', label: __('Messaged') },
    { key: 'sent', label: __('Sent') },
    { key: 'rate', label: __('Response Rate'), tip: __('Share of members sent the message who ordered within 14 days of it. Announcements and profile completions are left out.') },
    { key: 'costPerOrder', label: __('Cost per Order'), tip: __('Messaging cost for each member who ordered within 14 days. Voucher discounts are not included.') },
    { key: 'optOuts', label: __('Opt-outs'), tip: __('Members who opted out within 14 days of a message.') },
]);

/** No sort until a header is clicked: the channels' own order. */
const sort = ref<{ by: Column; descending: boolean } | null>(null);

function flip(by: Column): void {
    sort.value = { by, descending: sort.value?.by === by ? !sort.value.descending : true };
}

const sorted = computed(() => {
    const current = sort.value;

    if (current === null) {
        return rows.value;
    }

    return [...rows.value].sort((a, b) => {
        const x = a.values[current.by];
        const y = b.values[current.by];

        if (x === null || y === null) {
            return x === y ? a.order - b.order : x === null ? 1 : -1;
        }

        return (current.descending ? y - x : x - y) || a.order - b.order;
    });
});

useExportSection(() =>
    rows.value.length === 0
        ? null
        : {
              columns: [__('Channel'), ...columns.value.map((col) => col.label)],
              rows: sorted.value.map((row) => [textCell(row.name), ...columns.value.map((col) => figureCell(row.shown[col.key]))]),
          },
);

function arrow(by: Column): string {
    return sort.value?.by !== by ? '↕' : sort.value.descending ? '↓' : '↑';
}

function ariaSort(by: Column): 'ascending' | 'descending' | undefined {
    return sort.value?.by !== by ? undefined : sort.value.descending ? 'descending' : 'ascending';
}
</script>

<template>
    <div class="data-tbl-wrap">
        <table class="data-tbl perf-channels">
            <thead>
                <tr>
                    <th scope="col">{{ __('Channel') }}</th>
                    <th v-for="col in columns" :key="col.key" scope="col" class="r" :aria-sort="ariaSort(col.key)">
                        <span class="perf-channels-head">
                            <TipLabel v-if="col.tip" :tip="col.tip">{{ col.label }}</TipLabel>
                            <button
                                type="button"
                                class="data-tbl-sort"
                                :class="{ 'is-sorted': sort?.by === col.key }"
                                :aria-label="col.tip ? __('Sort by :column', { column: col.label }) : undefined"
                                :data-test="`sort-${col.key}`"
                                @click="flip(col.key)"
                            >
                                <template v-if="!col.tip">{{ col.label }}</template>
                                <span class="data-tbl-arrow" aria-hidden="true">{{ arrow(col.key) }}</span>
                            </button>
                        </span>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in sorted" :key="row.key" :data-test="`channel-${row.key}`">
                    <td>
                        <b>{{ row.name }}</b>
                    </td>
                    <td v-for="col in columns" :key="col.key" class="r tabular-nums">{{ row.shown[col.key] }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
