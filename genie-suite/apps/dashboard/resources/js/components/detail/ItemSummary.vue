<script setup lang="ts">
import { computed } from 'vue';
import DetailFacts from '@/components/detail/DetailFacts.vue';
import DetailMeta from '@/components/detail/DetailMeta.vue';
import DetailTrendCard from '@/components/detail/DetailTrendCard.vue';
import ItemMixes from '@/components/detail/ItemMixes.vue';
import { Panel } from '@/components/panel';
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { soldThrough } from '@/lib/detail-facts';
import type { DetailFact } from '@/lib/detail-facts';
import { formatCurrency, formatPercent } from '@/lib/format';
import { quadrantName } from '@/lib/menu-engineering';
import type { DashboardFilterState } from '@/types/dashboard';
import type { ItemSummaryProps } from '@/types/detail';

/**
 * A menu item's core content (hi-fi v1.2, Item Details): its Menu
 * Engineering group and where it sits in the menu, the Item Trend, its
 * Profile (its item type, then what one unit earns), and where, how and when
 * it sells (`ItemMixes`, HITL 44). Item Details puts it under
 * the page's filters; the slide-in under its header. It lays itself out by
 * its own width (`@container detail`).
 */
const props = defineProps<
    ItemSummaryProps & {
        filters: DashboardFilterState;
    }
>();

const FIGURES: MetricId[] = [
    'netSales',
    'unitsSold',
    'grossMargin',
    'grossProfit',
];

const parts = computed(() =>
    [
        props.item.category,
        props.item.subcategory === 'Uncategorized'
            ? null
            : props.item.subcategory,
    ].filter((part): part is string => !!part),
);

const group = computed(() =>
    props.group
        ? { text: __(quadrantName(props.group)), tone: props.group }
        : null,
);

const facts = computed<DetailFact[]>(() => {
    const unit = props.unitEconomics;
    const channels = soldThrough(props.mix.channels);

    return [
        ...(props.item.itemType
            ? [{ label: __('Item Type'), value: props.item.itemType }]
            : []),
        {
            label: __('List Price'),
            value:
                props.item.listPrice !== null
                    ? formatCurrency(props.item.listPrice, 2)
                    : __('Not listed'),
        },
        unit.price === null
            ? {
                  label: __('Profit per Unit'),
                  value: __('No units sold in this period.'),
              }
            : {
                  label: __('Profit per Unit'),
                  value: formatCurrency(unit.profit, 2),
                  sub: __(':price sold, less :cost recipe cost', {
                      price: formatCurrency(unit.price, 2),
                      cost: formatCurrency(unit.recipeCost, 2),
                  }),
              },
        {
            label: __('Food Cost'),
            value:
                unit.foodCostPct === null
                    ? __('No data')
                    : formatPercent(unit.foodCostPct),
        },
        channels.length > 0
            ? {
                  label: __('Sold At'),
                  count: String(channels.length),
                  chips: channels,
              }
            : { label: __('Sold At'), value: __('No sales in this period') },
    ];
});
</script>

<template>
    <div class="detail-summary">
        <DetailMeta :status="group" :parts="parts" />

        <DetailTrendCard
            :title="__('Item Trend')"
            :ids="FIGURES"
            :metrics="metrics"
            :filters="filters"
        />

        <Panel :title="__('Profile')" panel-class="detail-profile">
            <DetailFacts :facts="facts" />
        </Panel>

        <ItemMixes :mix="mix" />
    </div>
</template>
