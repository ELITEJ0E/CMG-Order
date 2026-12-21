<script setup lang="ts">
import { ref } from 'vue';
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { Panel, TipLabel } from '@/components/panel';
import { __ } from '@/i18n';
import { formatPercent, formatSignedNumber } from '@/lib/format';
import { daypartHours } from '@/lib/hours';
import { formatMetric } from '@/lib/metrics';
import type { ItemMixData, ItemPlaceRowData } from '@/types/generated/Menu';
import type { MixRowData } from '@/types/generated/Sales';

/**
 * Where, how and when a menu item sells (hi-fi v1.2 item slide-in, HITL 44):
 * Outlet Mix (by outlet or region, against each one's size), then its
 * Order Type, Channel and Daypart Mix. Each row's net sales is a bar behind
 * its name; the tables sort from their figure headers. Item Details and the
 * slide-in both draw it, under the Profile.
 */
defineProps<{
    mix: ItemMixData;
}>();

type Place = 'outlets' | 'regions';

const place = ref<Place>('outlets');

/** The places shown before Show All, as the prototype's Outlet Mix. */
const PLACES_SHOWN = 5;

const netSales = <Row extends { netSales: number }>(): FigureColumn<Row> => ({
    key: 'netSales',
    label: __('Net Sales'),
    text: (row) => formatMetric('netSales', row.netSales),
    value: (row) => row.netSales,
});

const share = <Row extends { sharePct: number }>(): FigureColumn<Row> => ({
    key: 'share',
    label: __('Share'),
    text: (row) => formatPercent(row.sharePct),
    value: (row) => row.sharePct,
});

/** The item's share there less the place's share of every item's: its lean. */
function vsOverall(row: ItemPlaceRowData): number {
    return row.sharePct - row.overallSharePct;
}

const placeColumns: FigureColumn<ItemPlaceRowData>[] = [
    netSales(),
    share(),
    {
        key: 'vsOverall',
        label: __('vs Overall'),
        text: (row) =>
            __(':pts pts', { pts: formatSignedNumber(vsOverall(row), 1) }),
        value: vsOverall,
    },
];

const mixColumns: FigureColumn<MixRowData>[] = [netSales(), share()];

const MIXES = [
    {
        key: 'orderTypes',
        title: 'Order Type Mix',
        tip: "This item's net sales share by order type",
        segment: 'Order Type',
    },
    {
        key: 'channels',
        title: 'Channel Mix',
        tip: "This item's net sales share by channel",
        segment: 'Channel',
    },
    {
        key: 'dayparts',
        title: 'Daypart Mix',
        tip: "This item's net sales share by daypart, so when it sells shows",
        segment: 'Daypart',
    },
] as const;
</script>

<template>
    <div class="detail-mixes">
        <Panel
            :title="__('Outlet Mix')"
            :tooltip="
                __(
                    'Where this item sells best, by outlet or region, against each one\'s size',
                )
            "
        >
            <template #actions>
                <SegmentedSwitch
                    v-model="place"
                    :aria-label="__('Outlet mix by')"
                    :options="[
                        { value: 'outlets', label: __('Outlets') },
                        { value: 'regions', label: __('Regions') },
                    ]"
                />
            </template>
            <FigureTable
                :key="place"
                :rows="mix[place]"
                :row-key="(row) => row.key"
                :name-label="place === 'outlets' ? __('Outlet') : __('Region')"
                :name="(row) => row.label"
                :columns="placeColumns"
                :size="(row) => row.netSales"
                :ranked-by="{ key: 'netSales', direction: 'desc' }"
                :limit="PLACES_SHOWN"
                :row-noun="place === 'outlets' ? __('Outlets') : __('Regions')"
            />
        </Panel>

        <Panel
            v-for="table in MIXES"
            :key="table.key"
            :title="__(table.title)"
            :tooltip="__(table.tip)"
        >
            <FigureTable
                :rows="mix[table.key]"
                :row-key="(row) => row.key"
                :name-label="__(table.segment)"
                :name="(row) => row.label"
                :columns="mixColumns"
                :size="(row) => row.netSales"
                :ranked-by="{ key: 'netSales', direction: 'desc' }"
                :limit="0"
            >
                <template v-if="table.key === 'dayparts'" #name="{ row }">
                    <TipLabel
                        v-if="daypartHours(row.label)"
                        :tip="daypartHours(row.label)!"
                        >{{ __(row.label) }}</TipLabel
                    >
                    <template v-else>{{ row.label }}</template>
                </template>
            </FigureTable>
        </Panel>
    </div>
</template>
