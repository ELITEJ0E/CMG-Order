<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { IconChevronRight, IconPlus } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import { changeOf } from '@/change';
import type { Better } from '@/change';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import ValueMap from '@/components/charts/ValueMap.vue';
import type { MapPoint } from '@/components/charts/ValueMap.vue';
import DistTable from '@/components/page/DistTable.vue';
import type { DistPart } from '@/components/page/DistTable.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import KpiCard from '@/components/page/KpiCard.vue';
import PageBar from '@/components/page/PageBar.vue';
import Panel from '@/components/page/Panel.vue';
import RankTable from '@/components/page/RankTable.vue';
import type { RankRow } from '@/components/page/RankTable.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { __, formatMoney, formatNumber, formatPercent, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { comparisonLine, periodSearch, withPeriod } from '@/periodScope';
import { openRecord } from '@/records';
import type { AnalyticsBase, SharedProps, VoucherMeasure, VoucherOverview, VoucherOverviewRow } from '@/types/cdp';
import { voucherPageHref } from '@/vouchers';

/**
 * Voucher Performance (CDP hi-fi v1.0 `voucher-performance.html`, HITL 3 group A): what every Voucher used in the
 * chosen dates cost and brought in, against the period before; each Voucher's discount against its order sales, and
 * the best of them; who used them; and whether they came back without one. The figures are each Voucher's page's, by
 * the same rules, so a row here agrees with the Voucher.
 */
const props = defineProps<
    AnalyticsBase & {
        hasVouchers: boolean;
        performance?: VoucherOverview;
    }
>();

const page = usePage<SharedProps>();
const manages = computed(() => page.props.nav.vouchers);
/** All Vouchers, for staff who manage them, over the dates this page shows. */
const allVouchersHref = computed(() => withPeriod('/vouchers', props.period?.query ?? null));

const money = (sen: number): string => formatMoney(sen, 'MYR');
/** Voucher ROI: sales less discount for each ringgit of discount, as the prototype prints it (RM 4.12). */
const roi = (ratio: number): string => formatMoney(Math.round(ratio * 100), 'MYR');
const dash = '—';

// ---- The four cards, with no basis line under the figure (prototype v1.1 `voucher-performance.html`: `kpiCard` gets
// no `basis`). Each opens its figure's page (A1b), over the same dates.

const MEASURE_PAGES: Record<VoucherMeasure, string> = {
    used: 'vouchers-used',
    discount: 'discount-given',
    sales: 'voucher-order-sales',
    roi: 'voucher-roi',
};

type Card = { key: VoucherMeasure; label: string; tooltip: string; value: string; better: Better };

const cards = computed(() => {
    const performance = props.performance;

    if (!performance || !props.period) {
        return [];
    }

    const { now, before, series } = performance;
    const list: Card[] = [
        {
            key: 'used',
            label: __('Vouchers Used'),
            tooltip: __('Vouchers Members used on their orders in the chosen dates, less those voided or refunded in full.'),
            value: formatNumber(now.used),
            better: 'higher',
        },
        {
            key: 'discount',
            label: __('Discount Given'),
            tooltip: __('What the vouchers used in the chosen dates took off their orders, or for a cash voucher what it paid.'),
            value: money(now.discount),
            better: 'lower',
        },
        {
            key: 'sales',
            label: __('Voucher Order Sales'),
            tooltip: __('Order value, before the discount, of orders where the voucher was used.'),
            value: money(now.sales),
            better: 'higher',
        },
        {
            key: 'roi',
            label: __('Voucher ROI'),
            tooltip: __('The order sales of the vouchers that cost a discount, less the discount, for each RM 1 of discount.'),
            value: now.roi === null ? dash : roi(now.roi),
            better: 'higher',
        },
    ];
    const against = comparisonLine(props.period);

    return list.map((card) => ({
        ...card,
        change: changeOf(now[card.key], before?.[card.key] ?? null, { better: card.better }),
        against,
        note: __('in the chosen dates'),
        spark: series[card.key],
        href: `/vouchers/performance/${MEASURE_PAGES[card.key]}${periodSearch(props.period?.query ?? {})}`,
    }));
});

const used = computed(() => (props.performance?.vouchers ?? []).filter((voucher) => voucher.used > 0));
const none = __('No vouchers were used in the chosen dates.');

/** Each Voucher opens its page for the same dates, for everyone who sees this one (HITL 53). */
function voucherHref(voucher: VoucherOverviewRow): string {
    return voucherPageHref(voucher.id, props.period?.query);
}

/** The top five by a figure, largest first, then the most used; each on a bar of its size against the first. */
function ranked(rows: VoucherOverviewRow[], value: (row: VoucherOverviewRow) => number | null, shown: (row: VoucherOverviewRow) => [string, string]): RankRow[] {
    const top = rows
        .filter((row) => value(row) !== null)
        .sort((a, b) => (value(b) ?? 0) - (value(a) ?? 0) || b.used - a.used)
        .slice(0, 5);
    const largest = Math.max(...top.map((row) => value(row) ?? 0), Number.EPSILON);

    return top.map((row) => {
        const [figure, support] = shown(row);

        return { key: row.id, name: row.name, bar: Math.max(0, value(row) ?? 0) / largest, value: figure, support, href: voucherHref(row) };
    });
}

// ---- Discount and Sales: one bubble a Voucher used, its discount against its order sales, on doubling scales.

const mapPoints = computed<MapPoint[]>(() =>
    used.value
        .filter((voucher) => voucher.discount > 0 && voucher.sales > 0)
        .map((voucher) => ({
            id: voucher.id,
            name: voucher.name,
            x: voucher.discount / 100,
            y: voucher.sales / 100,
            size: 1,
            color: 'var(--series-1)',
            rows: [
                [__('Discount Given'), money(voucher.discount)],
                [__('Voucher Order Sales'), money(voucher.sales)],
                [__('Voucher ROI'), voucher.roi === null ? dash : roi(voucher.roi)],
            ],
        })),
);

const ringgit = (value: number): string => __('RM :amount', { amount: formatNumber(value) });

function openVoucher(id: number | string): void {
    openRecord(voucherPageHref(id, props.period?.query));
}

// ---- Best Performing Vouchers: the top five by Voucher ROI, or by Use Rate. No Show All: the whole list is All Vouchers.

type TopBy = 'roi' | 'useRate';
const topBy = ref<TopBy>('roi');
const topOptions = computed(() => [
    { value: 'roi' as const, label: __('Voucher ROI') },
    { value: 'useRate' as const, label: __('Use Rate') },
]);
const topRows = computed(() =>
    topBy.value === 'roi'
        ? ranked(
              used.value,
              (row) => row.roi,
              (row) => [row.roi === null ? dash : roi(row.roi), money(row.sales)],
          )
        : ranked(
              used.value,
              (row) => row.useRate,
              (row) => [row.useRate === null ? dash : formatShare(row.useRate), formatNumber(row.used)],
          ),
);

// ---- New and Won Back Members: the uses by who made them, then the top five by the tab's group.

type WhoBy = 'new' | 'wonBack';
const whoBy = ref<WhoBy>('new');
const whoOptions = computed(() => [
    { value: 'new' as const, label: __('New Members') },
    { value: 'wonBack' as const, label: __('Won Back') },
]);
const whoParts = computed<DistPart[]>(() => {
    const who = props.performance?.who;

    return who
        ? [
              { key: 'new', label: __('New Members'), count: who.new, color: 'var(--data-1)' },
              { key: 'wonBack', label: __('Won Back'), count: who.wonBack, color: 'var(--heat-4)' },
              { key: 'regular', label: __('Regulars'), count: who.regular, color: 'var(--axis)' },
          ]
        : [];
});
const whoRows = computed(() =>
    ranked(
        used.value.filter((row) => (row.who?.[whoBy.value] ?? 0) > 0),
        (row) => row.who?.[whoBy.value] ?? null,
        // Whole percents in the rankings, as the prototype's (`pct0`): the share of the Voucher's uses, since the groups count uses (v1.1).
        (row) => [formatNumber(row.who?.[whoBy.value] ?? 0), formatPercent((row.who?.[whoBy.value] ?? 0) / Math.max(1, row.used))],
    ),
);

// ---- Repeat Orders: the uses by when their Member next ordered with no voucher, then the top five by the tab.

type BackBy = 'back30' | 'back60';
const backBy = ref<BackBy>('back30');
const backOptions = computed(() => [
    { value: 'back30' as const, label: __('Back Within 30 Days') },
    { value: 'back60' as const, label: __('Back Within 60 Days') },
]);
const repeatParts = computed<DistPart[]>(() => {
    const repeat = props.performance?.repeat;

    if (!repeat) {
        return [];
    }

    const parts: DistPart[] = [
        { key: 'within30', label: __('Within 30 Days'), count: repeat.within30, color: 'var(--data-1)' },
        { key: 'within60', label: __('31 to 60 Days'), count: repeat.within60, color: 'var(--heat-4)' },
        { key: 'notBack', label: __('Not Back in 60 Days'), count: repeat.notBack, color: 'var(--axis)' },
    ];

    // Uses under 60 days ago whose Member has not been back yet: too soon to say (as each Voucher's page).
    return repeat.tooSoon > 0 ? [...parts, { key: 'tooSoon', label: __('Too Soon to Tell'), count: repeat.tooSoon, color: 'var(--line)' }] : parts;
});
const backRows = computed(() =>
    ranked(
        used.value,
        (row) => row[backBy.value],
        (row) => [formatPercent(row[backBy.value] ?? 0), formatNumber(row.judged)],
    ),
);
</script>

<template>
    <CdpLayout :title="__('Voucher Performance')">
        <EmptyCard
            v-if="!hasVouchers"
            :title="__('No vouchers yet')"
            :line="__('Make an offer members can use at the counter or online.')"
            :action="manages ? { label: __('New Voucher'), href: '/vouchers/create' } : null"
            data-test="no-vouchers"
        />

        <template v-else-if="unavailable || !period || !asOf || !firstOrderOn || !performance">
            <PageBar v-if="manages">
                <Link :href="allVouchersHref" class="page-btn page-btn--sec">{{ __('All Vouchers') }}<IconChevronRight aria-hidden="true" /></Link>
            </PageBar>
            <AnalyticsEmpty :unavailable="unavailable" />
        </template>

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare>
                <template v-if="manages" #actions>
                    <Link :href="allVouchersHref" class="page-btn page-btn--sec" data-test="all-vouchers">{{ __('All Vouchers') }}<IconChevronRight aria-hidden="true" /></Link>
                    <Link href="/vouchers/create" class="page-btn" data-test="add-voucher"><IconPlus aria-hidden="true" />{{ __('Add Voucher') }}</Link>
                </template>
            </PeriodPicker>

            <div class="@container">
                <div class="kpi-grid" data-test="kpis">
                    <KpiCard
                        v-for="card in cards"
                        :key="card.key"
                        :label="card.label"
                        :tooltip="card.tooltip"
                        :value="card.value"
                        :change="card.change"
                        :against="card.against"
                        :note="card.note"
                        :spark="card.spark"
                        :href="card.href"
                        :data-test="`kpi-${card.key}`"
                    />
                </div>
            </div>

            <div class="@container">
                <div class="panel-pair">
                    <Panel :title="__('Discount and Sales')" :description="__('Vouchers used in the chosen dates, discount given against order sales')" data-test="discount-sales">
                        <ValueMap
                            v-if="mapPoints.length > 0"
                            :points="mapPoints"
                            :noun="__('Voucher')"
                            :x-label="__('Discount Given')"
                            :y-label="__('Voucher Order Sales')"
                            :aria-label="__('Discount and Sales: discount given against voucher order sales, one bubble per voucher')"
                            :x-tick="ringgit"
                            :y-tick="ringgit"
                            :x-base="10"
                            :y-base="10"
                            :diameter="14"
                            :opens="true"
                            :ratio="performance.now.roi === null ? null : performance.now.roi + 1"
                            :ratio-label="performance.now.roi === null ? undefined : __('All vouchers: :roi Voucher ROI', { roi: roi(performance.now.roi) })"
                            @toggle="openVoucher"
                        />
                        <p v-else class="data-tbl-empty">{{ none }}</p>
                    </Panel>

                    <Panel
                        :title="__('Best Performing Vouchers')"
                        :description="topBy === 'roi' ? __('Voucher order sales less the discount, for each RM 1 of discount') : __('The copies issued in the chosen dates that have been used')"
                        data-test="top-vouchers"
                    >
                        <template #actions>
                            <SegmentedSwitch v-model="topBy" :options="topOptions" :aria-label="__('Best Performing Vouchers ranking')" />
                        </template>
                        <RankTable
                            v-if="topRows.length > 0"
                            :rows="topRows"
                            :heads="[__('Voucher'), topBy === 'roi' ? __('Voucher ROI') : __('Use Rate'), topBy === 'roi' ? __('Voucher Order Sales') : __('Used')]"
                        />
                        <p v-else class="data-tbl-empty">{{ none }}</p>
                    </Panel>
                </div>
            </div>

            <div class="@container">
                <div class="panel-pair">
                    <Panel :title="__('New and Won Back Members')" :description="__('Voucher uses in the chosen dates, by who used them')" data-test="voucher-who">
                        <template #actions>
                            <SegmentedSwitch v-model="whoBy" :options="whoOptions" :aria-label="__('New and Won Back Members ranking')" />
                        </template>
                        <p v-if="performance.now.used === 0" class="data-tbl-empty">{{ none }}</p>
                        <p v-else-if="!performance.who" class="data-tbl-empty" data-test="who-unavailable">
                            {{ __('Who used them couldn\'t be read just now. Try again in a few minutes.') }}
                        </p>
                        <template v-else>
                            <DistTable :parts="whoParts" keyed />
                            <RankTable v-if="whoRows.length > 0" :rows="whoRows" :heads="[__('Voucher'), whoBy === 'new' ? __('New Members') : __('Won Back'), __('Share of Uses')]" />
                            <p v-else class="data-tbl-empty">
                                {{ whoBy === 'new' ? __('No voucher was used on a member\'s first order.') : __('No voucher was used by a member who was Dormant.') }}
                            </p>
                        </template>
                    </Panel>

                    <Panel :title="__('Repeat Orders')" :description="__('Voucher uses followed by an order with no voucher')" data-test="voucher-repeat">
                        <template #actions>
                            <SegmentedSwitch v-model="backBy" :options="backOptions" :aria-label="__('Repeat Orders ranking')" />
                        </template>
                        <p v-if="performance.now.used === 0" class="data-tbl-empty">{{ none }}</p>
                        <template v-else>
                            <DistTable :parts="repeatParts" keyed />
                            <RankTable
                                v-if="backRows.length > 0"
                                :rows="backRows"
                                :heads="[__('Voucher'), backBy === 'back30' ? __('Back Within 30 Days') : __('Back Within 60 Days'), __('Uses')]"
                            />
                            <p v-else class="data-tbl-empty">{{ __('No voucher use can be judged yet: each was under 60 days ago and its member has not been back.') }}</p>
                        </template>
                    </Panel>
                </div>
            </div>
        </template>
    </CdpLayout>
</template>
