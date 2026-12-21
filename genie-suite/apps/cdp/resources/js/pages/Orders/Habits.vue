<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { analyticsQuery } from '@/analytics';
import { changeOf } from '@/change';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import OutletFilter from '@/components/analytics/OutletFilter.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import WeekdayHourHeat from '@/components/measure/WeekdayHourHeat.vue';
import ChoicePill from '@/components/page/ChoicePill.vue';
import DistTable from '@/components/page/DistTable.vue';
import type { DistPart } from '@/components/page/DistTable.vue';
import KpiCard from '@/components/page/KpiCard.vue';
import Panel from '@/components/page/Panel.vue';
import RankTable from '@/components/page/RankTable.vue';
import type { RankRow } from '@/components/page/RankTable.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { hourLabel } from '@/hours';
import { __, formatDecimal, formatFixed, formatNumber, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { comparisonLine } from '@/periodScope';
import type { AnalyticsBase, HabitsMembers, HabitsPair, HabitsReading, OutletChoice } from '@/types/cdp';

/**
 * Ordering Habits (CDP hi-fi v1.0 `habits.html`; HITL 3 group A, A4): when and what Members order, at the outlets
 * picked. Four figure cards, each opening its page; Member Orders follows the Outlets filter, the other three are
 * brand-wide and say so when outlets are picked. Then When Members Order (the weekday by hour heatmap with Busiest Time
 * and Quietest While Open over it), Frequently Bought Together, and Discount Reliance, which comes with Vouchers.
 * Members' orders only; totals only, never a Member.
 */
const props = defineProps<
    AnalyticsBase & {
        outlets?: OutletChoice;
        habits?: HabitsReading;
        itemNames?: Record<string, string>;
    }
>();

const DAYS = [__('Mon'), __('Tue'), __('Wed'), __('Thu'), __('Fri'), __('Sat'), __('Sun')];

const query = computed(() => analyticsQuery(props.period, props.outlets?.picked));
const picked = computed(() => props.outlets?.picked != null);

function perMember(point: HabitsMembers): number | null {
    return point.members === 0 ? null : point.orders / point.members;
}

function repeatRate(point: HabitsMembers): number | null {
    return point.members === 0 ? null : point.repeat / point.members;
}

/** "1 day", "12 days", "4.5 days": a median of an even count falls between two gaps. */
function days(value: number): string {
    return value === 1 ? __('1 day') : __(':count days', { count: Number.isInteger(value) ? formatNumber(value) : formatDecimal(value, 1) });
}

const cards = computed(() => {
    const reading = props.habits;

    if (!reading || !props.period) {
        return [];
    }

    const own = { against: comparisonLine(props.period), note: __('in the chosen dates') };
    // The brand-wide cards say so where the page is at some outlets (`kpiCaption('flow', {brand})`).
    const allOutlets = (words: string): string => (picked.value ? __(':against, all outlets', { against: words }) : words);
    const brand = { against: allOutlets(own.against), note: allOutlets(own.note) };
    const members = reading.members;
    const opm = perMember(members.now);
    const rate = repeatRate(members.now);

    return [
        {
            key: 'memberOrders',
            label: __('Member Orders'),
            tooltip: __('Orders placed by members in the dates.'),
            value: formatNumber(reading.memberOrders.now),
            change: changeOf(reading.memberOrders.now, reading.memberOrders.before),
            ...own,
            spark: reading.memberOrders.series,
            href: `/orders/habits/member-orders${query.value}`,
        },
        {
            key: 'ordersPerMember',
            label: __('Orders per Member'),
            tooltip: __('Member orders in the dates divided by the members who placed them.'),
            value: opm === null ? __('No orders') : formatFixed(opm, 2),
            change: changeOf(opm, members.before ? perMember(members.before) : null),
            ...brand,
            spark: members.series.map(perMember),
            href: `/orders/habits/orders-per-member${query.value}`,
        },
        {
            key: 'cadence',
            label: __('Median Visit Cadence'),
            tooltip: __('The middle gap in days between one order and the next, across members who ordered more than once, at any outlet. Two orders on one day are 0 days apart.'),
            value: reading.cadence.now === null ? __('No repeat visits') : days(reading.cadence.now),
            change: changeOf(reading.cadence.now, reading.cadence.before, { better: 'lower' }),
            ...brand,
            spark: reading.cadence.series,
            href: `/orders/habits/visit-cadence${query.value}`,
        },
        {
            key: 'repeatRate',
            label: __('Repeat Rate'),
            tooltip: __('Members who ordered more than once in the dates, as a share of members who ordered.'),
            value: rate === null ? __('No orders') : formatShare(rate),
            change: changeOf(rate, members.before ? repeatRate(members.before) : null, { rate: true }),
            ...brand,
            spark: members.series.map(repeatRate),
            href: `/orders/habits/repeat-rate${query.value}`,
        },
    ];
});

// ---- When Members Order: Busiest Time and Quietest While Open over the heatmap.

const busiest = computed(() => {
    const top = props.habits?.heat.busiest;

    return top ? `${DAYS[top.weekday - 1]} ${hourLabel(top.hour)}` : null;
});

const quietest = computed(() => {
    const first = props.habits?.heat.quietest;

    return first == null ? null : __(':from to :to', { from: hourLabel(first), to: hourLabel(first + 2) });
});

// ---- Frequently Bought Together: Top Pairs, or what Members add to one item. The tab and the item stay for the visit.

type View = 'pairs' | 'item';

const KEPT = 'cdp.habits.together';

function kept(): { view?: View; item?: string } {
    try {
        return JSON.parse(sessionStorage.getItem(KEPT) ?? '{}');
    } catch {
        return {};
    }
}

const view = ref<View>(kept().view === 'item' ? 'item' : 'pairs');
const item = ref<string>(kept().item ?? '');

const items = computed(() => props.habits?.together.items ?? []);

// The item kept, while it still has orders in the dates; else the one with the most.
watch(
    items,
    (list) => {
        if (!list.some((each) => each.item === item.value)) {
            item.value = list[0]?.item ?? '';
        }
    },
    { immediate: true },
);

watch([view, item], () => {
    try {
        sessionStorage.setItem(KEPT, JSON.stringify({ view: view.value, item: item.value }));
    } catch {
        // A browser without storage starts on Top Pairs each time.
    }
});

function itemName(code: string): string {
    return props.itemNames?.[code] ?? code;
}

const itemOptions = computed(() => items.value.map((each) => ({ value: each.item, label: itemName(each.item) })));

function tipOf(pair: HabitsPair): string {
    return __('Bought together :times times more than chance', { times: formatDecimal(pair.lift, 1) });
}

const pairRows = computed<RankRow[]>(() => {
    const pairs = props.habits?.together.pairs ?? [];
    const top = Math.max(1, ...pairs.map((pair) => pair.together));

    return pairs.map((pair) => ({
        key: `${pair.first}+${pair.second}`,
        name: `${itemName(pair.first)} + ${itemName(pair.second)}`,
        bar: pair.together / top,
        value: formatNumber(pair.together),
        support: formatShare(pair.attach),
        tip: tipOf(pair),
        href: null,
    }));
});

const addOnRows = computed<RankRow[]>(() =>
    (props.habits?.together.addOns[item.value] ?? []).map((pair) => ({
        key: pair.second,
        name: itemName(pair.second),
        bar: pair.attach,
        value: formatShare(pair.attach),
        support: formatNumber(pair.together),
        tip: tipOf(pair),
        href: null,
    })),
);

const at = computed(() => (picked.value ? __(' at the outlets picked') : ''));

// ---- Discount Reliance: the Members who ordered, by the share of their orders a Voucher paid for.

const reliance = computed<DistPart[]>(() => {
    const parts = props.habits?.reliance;

    if (!parts) {
        return [];
    }

    return [
        { key: 'never', label: __('Never'), count: parts.never, color: 'var(--heat-2)' },
        { key: 'sometimes', label: __('Now and then (under 25%)'), count: parts.sometimes, color: 'var(--heat-3)' },
        { key: 'often', label: __('Often (25% to 50%)'), count: parts.often, color: 'var(--heat-4)' },
        { key: 'mostly', label: __('Mostly on discount (over 50%)'), count: parts.mostly, color: 'var(--heat-5)' },
    ];
});

const relied = computed(() => reliance.value.reduce((sum, part) => sum + part.count, 0));
</script>

<template>
    <CdpLayout :title="__('Ordering Habits')">
        <AnalyticsEmpty v-if="unavailable || !period || !asOf || !firstOrderOn || !habits || !outlets" :unavailable="unavailable" />

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare>
                <OutletFilter :choice="outlets" />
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

            <Panel :title="__('When Members Order')" :description="__('Member orders by weekday and hour, opening hours only')" data-test="habits-heat">
                <template v-if="habits.heat.cells.length > 0">
                    <div class="heat-figs">
                        <span :title="__('The hour with the most member orders.')">
                            {{ __('Busiest Time') }}: <b data-test="busiest">{{ busiest }}</b>
                        </span>
                        <span v-if="quietest" :title="__('The quietest two hours, Monday to Thursday, between 8am and 10pm.')">
                            {{ __('Quietest While Open') }}: <b data-test="quietest">{{ quietest }}</b>, {{ __('Monday to Thursday') }}
                        </span>
                    </div>
                    <WeekdayHourHeat :cells="habits.heat.cells" />
                </template>
                <p v-else class="data-tbl-empty">{{ __('No member orders:at in the chosen dates.', { at }) }}</p>
            </Panel>

            <div class="@container">
                <div class="panel-pair">
                    <Panel
                        :title="__('Frequently Bought Together')"
                        :description="view === 'pairs' ? __('Pairs members buy together more than chance, ranked by orders together') : __('What members add to the chosen item, ranked by attach rate')"
                        data-test="habits-together"
                    >
                        <template #actions>
                            <SegmentedSwitch
                                v-model="view"
                                :options="[
                                    { value: 'pairs', label: __('Top Pairs') },
                                    { value: 'item', label: __('By Item') },
                                ]"
                                :aria-label="__('Frequently Bought Together view')"
                            />
                        </template>

                        <template v-if="view === 'pairs'">
                            <RankTable v-if="pairRows.length > 0" :rows="pairRows" :heads="[__('Pair'), __('Orders Together'), __('Attach Rate')]" />
                            <p v-else class="data-tbl-empty">{{ __('No pair was bought together more than chance:at in the chosen dates.', { at }) }}</p>
                        </template>
                        <template v-else>
                            <div v-if="itemOptions.length > 0" class="together-pick">
                                <ChoicePill v-model="item" :label="itemName(item)" :options="itemOptions" :name="__('Item')" chevron small test-id="together-item" />
                            </div>
                            <RankTable v-if="addOnRows.length > 0" :rows="addOnRows" :heads="[__('Item'), __('Attach Rate'), __('Orders Together')]" />
                            <p v-else class="data-tbl-empty">{{ __('No other item came with this one often enough:at in the chosen dates.', { at }) }}</p>
                        </template>
                    </Panel>

                    <Panel
                        v-if="habits.reliance"
                        :title="__('Discount Reliance')"
                        :description="__('Members who ordered, by share of their orders with a voucher')"
                        data-test="habits-reliance"
                    >
                        <DistTable v-if="relied > 0" :parts="reliance" :heads="[__('Voucher Use'), __('Members')]" />
                        <p v-else class="data-tbl-empty">{{ __('No member orders:at in the chosen dates.', { at }) }}</p>
                    </Panel>
                </div>
            </div>
        </template>
    </CdpLayout>
</template>
