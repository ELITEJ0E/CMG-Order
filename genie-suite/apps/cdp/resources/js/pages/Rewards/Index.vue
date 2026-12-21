<script setup lang="ts">
import type { LedgerColumn, LedgerFilters, LedgerFilterValue, LedgerSort } from '@genie/ui/components/ledger-table';
import { Link, usePage } from '@inertiajs/vue3';
import { IconInfoCircle, IconPlus, IconTicket } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import { useShownColumns } from '@/components/list/columns';
import EditColumns from '@/components/list/EditColumns.vue';
import ListBar from '@/components/list/ListBar.vue';
import ListTable from '@/components/list/ListTable.vue';
import ListTabs from '@/components/list/ListTabs.vue';
import type { ListTab } from '@/components/list/ListTabs.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import PageBar from '@/components/page/PageBar.vue';
import Panel from '@/components/page/Panel.vue';
import { __, formatNumber, formatPercent } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import type { AnalyticsPeriod, RewardRow, SharedProps } from '@/types/cdp';
import { malaysianToday, rewardStage, rewardState, rewardTiersText, termsText, validForText, voucherStageLabel, voucherStageTone, voucherTypeLabel } from '@/vouchers';
import type { VoucherStage } from '@/vouchers';

/**
 * Points-to-voucher (CDP prototype v1.1 `rewards-catalogue.html`): the Rewards, each a Voucher offered for points in the
 * mobile app, on All Vouchers' list card, under the period bar: Redemptions, Used and Points Spent count the chosen
 * dates (LR-17); nothing on the list compares, so the bar has no Previous Period (W11 deviation). It opens on the
 * columns a points catalogue needs (Status second, LR-18; Points Price, Eligible Tiers, Redemptions, Points Spent)
 * with the rest under Edit Columns; All Vouchers' tabs and Status (HITL 46), a search over
 * the names, sortable columns. The prototype's rows are Vouchers; the CDP's are Rewards, so a row opens the Reward and
 * the Voucher it gives is a column. Rewards are few, so the page holds them all. While the loyalty programme does not let
 * Members claim vouchers with points (HITL 37), a note says the shop is empty, and links to the switch for those who
 * configure loyalty.
 */
const props = defineProps<{
    rewards: RewardRow[];
    /** The dates the counts are in; null before the Tenant's first POS Order, when they count every day. */
    period: AnalyticsPeriod | null;
    firstOrderOn: string | null;
    asOf: string;
    /** Whether Members can claim vouchers with points now: off, the Mobile App's reward shop is empty. */
    pointsToVoucher: boolean;
}>();

const canConfigureLoyalty = computed(() => usePage<SharedProps>().props.nav.loyalty);

const dash = '—';

/** A column, the Edit Columns section it is listed under, and the value it sorts by. */
type RewardColumn = LedgerColumn<RewardRow> & { section: string; sortBy: (row: RewardRow) => string | number | null };

const typeOf = (row: RewardRow): string => voucherTypeLabel({ kind: row.voucher.kind, terms: row.voucher.terms });
const today = malaysianToday();
const stageOf = (row: RewardRow): VoucherStage => rewardStage(row, today);
const useRate = (row: RewardRow): number | null => (row.counts.exchanged === 0 ? null : row.counts.used / row.counts.exchanged);

const columns = computed<RewardColumn[]>(() => {
    const reward = __('Reward');
    const voucher = __('Voucher');
    const results = __('Results');
    const count = (key: string, label: string, sortBy: (row: RewardRow) => number): RewardColumn => ({
        key, label, section: results, width: 120, align: 'end', sortable: true, sortFirst: 'desc', sortBy, value: (row) => formatNumber(sortBy(row)),
    });

    return [
        { key: 'name', label: __('Reward'), section: '', width: 220, sortable: true, sortBy: (row) => row.name.toLowerCase(), value: (row) => row.name },
        { key: 'status', label: __('Status'), section: reward, width: 120, sortable: true, sortBy: stageOf, value: (row) => voucherStageLabel(stageOf(row)) },
        { key: 'voucher', label: __('Voucher'), section: voucher, width: 200, sortable: true, sortBy: (row) => row.voucher.name.toLowerCase(), value: (row) => row.voucher.name },
        {
            key: 'type',
            label: __('Type'),
            section: voucher,
            width: 130,
            sortable: true,
            filter: { kind: 'oneOf', options: [{ value: 'discount', label: __('Discount') }, { value: 'cash', label: __('Cash voucher') }] },
            sortBy: typeOf,
            value: typeOf,
        },
        { key: 'points', label: __('Points Price'), section: reward, width: 120, align: 'end', sortable: true, sortBy: (row) => row.points, value: (row) => formatNumber(row.points) },
        { key: 'tiers', label: __('Eligible Tiers'), section: reward, width: 160, sortable: true, sortBy: (row) => rewardTiersText(row.tiers).toLowerCase(), value: (row) => rewardTiersText(row.tiers) },
        {
            key: 'validFor',
            label: __('Valid For'),
            section: voucher,
            width: 140,
            sortable: true,
            sortBy: (row) => (row.voucher.validity.mode === 'days' ? (row.voucher.validity.days ?? 0) : row.voucher.validity.mode),
            value: (row) => validForText(row.voucher.validity, row.voucher.terms.valid_until),
        },
        { key: 'terms', label: __('Terms'), section: voucher, width: 360, sortable: false, sortBy: () => null, value: (row) => termsText(row.voucher.terms) },
        { ...count('redemptions', __('Redemptions'), (row) => row.counts.exchanged), tip: __('Times members claimed it with points, in the chosen dates.') },
        { ...count('used', __('Used'), (row) => row.counts.used), tip: __('Of those claimed in the chosen dates, how many were used.') },
        {
            key: 'rate',
            label: __('Use Rate'),
            tip: __('Used as a share of those claimed.'),
            section: results,
            width: 110,
            align: 'end',
            sortable: true,
            sortFirst: 'desc',
            sortBy: useRate,
            value: (row) => {
                const rate = useRate(row);

                return rate === null ? dash : formatPercent(rate);
            },
        },
        { ...count('spent', __('Points Spent'), (row) => row.counts.spent), tip: __('Points members spent claiming it, in the chosen dates.') },
    ];
});

/** The Reward's name is always shown: Edit Columns lists the others. */
const pickable = computed(() => columns.value.filter((column) => column.key !== 'name'));
/** The prototype's (`VM.listCols` with the catalogue's own), Status second. */
const DEFAULTS = ['status', 'type', 'points', 'tiers', 'validFor', 'redemptions', 'used', 'rate', 'spent'];

/** The columns shown, kept per browser. */
const picked = useShownColumns('cdp.rewards.columns', { known: pickable.value.map((column) => column.key), defaults: DEFAULTS });
const visible = computed(() => ['name', ...picked.value]);

/** The prototype's sort: cheapest first. */
const tab = ref<'all' | VoucherStage>('all');
const search = ref('');
const filters = ref<LedgerFilters>({});
const sort = ref<LedgerSort>({ key: 'points', descending: false });

const filtered = computed(() => search.value.trim() !== '' || Object.keys(filters.value).length > 0);

/** The Rewards the search and the column filters leave, before the tab: what each tab counts (`tablefilter.js`). */
const matching = computed(() => {
    const words = search.value.trim().toLowerCase();
    const kinds = filters.value.type?.oneOf ?? [];

    return props.rewards
        .filter((row) => words === '' || [row.name, row.voucher.name, typeOf(row)].join(' ').toLowerCase().includes(words))
        .filter((row) => kinds.length === 0 || kinds.includes(row.voucher.kind));
});

const rewardTabs = computed((): ListTab[] => {
    const count = (stage: VoucherStage): number => matching.value.filter((row) => stageOf(row) === stage).length;

    return [
        { key: 'all', label: __('All'), count: matching.value.length },
        { key: 'running', label: __('Running'), count: count('running') },
        { key: 'scheduled', label: __('Scheduled'), count: count('scheduled') },
        { key: 'paused', label: __('Paused'), count: count('paused') },
        { key: 'draft', label: __('Drafts'), count: count('draft') },
        { key: 'ended', label: __('Ended'), count: count('ended') },
    ];
});

const rows = computed(() => {
    const column = columns.value.find((one) => one.key === sort.value.key) ?? columns.value[0];
    const direction = sort.value.descending ? -1 : 1;

    return matching.value
        .filter((row) => tab.value === 'all' || stageOf(row) === tab.value)
        .sort((a, b) => {
            const left = column.sortBy(a);
            const right = column.sortBy(b);

            // A Reward with nothing to sort by goes last whichever way, then by name.
            if (left === null || right === null) {
                return left === right ? a.name.localeCompare(b.name) : left === null ? 1 : -1;
            }

            return (left < right ? -1 : left > right ? 1 : 0) * direction || a.name.localeCompare(b.name);
        });
});

function filterBy(key: string, value: LedgerFilterValue | null): void {
    const next = { ...filters.value };

    if (value === null) {
        delete next[key];
    } else {
        next[key] = value;
    }

    filters.value = next;
}

function clear(): void {
    search.value = '';
    filters.value = {};
}

</script>

<template>
    <CdpLayout :title="__('Points-to-voucher')">
        <PeriodPicker v-if="period && firstOrderOn" :period="period" :first-order-on="firstOrderOn" :as-of="asOf">
            <template #actions>
                <Link href="/rewards/create" class="page-btn" data-test="new-reward"><IconPlus aria-hidden="true" />{{ __('Add Claimable Voucher') }}</Link>
            </template>
        </PeriodPicker>
        <PageBar v-else>
            <Link href="/rewards/create" class="page-btn" data-test="new-reward"><IconPlus aria-hidden="true" />{{ __('Add Claimable Voucher') }}</Link>
        </PageBar>

        <p v-if="!pointsToVoucher" class="form-note" data-test="points-to-voucher-off">
            <IconInfoCircle aria-hidden="true" />
            <span>
                {{ __('Members cannot claim vouchers with points now: it is turned off in the loyalty rules, so the reward shop in the app is empty.') }}
                <Link v-if="canConfigureLoyalty" href="/loyalty/edit/points">{{ __('Change it in Loyalty Rules') }}</Link>
            </span>
        </p>

        <EmptyCard
            v-if="rewards.length === 0"
            :title="__('No points-to-voucher rewards yet')"
            :line="__('Members claim these vouchers with their points.')"
            :action="{ label: __('Add Claimable Voucher'), href: '/rewards/create' }"
            data-test="rewards-empty"
        />

        <Panel v-else :title="__('Points-to-voucher')" panel-class="list-card" data-test="rewards-card">

            <ListTabs v-model="tab" :tabs="rewardTabs" :label="__('Reward views')" data-test="reward-tabs" />

            <ListBar v-model:search="search" :placeholder="__('Search vouchers')" :count="__('Showing :shown of :total vouchers', { shown: formatNumber(rows.length), total: formatNumber(rewards.length) })" :filtered="filtered" @clear="clear">
                <EditColumns v-model="picked" :columns="pickable" :defaults="DEFAULTS" />
            </ListBar>

            <ListTable
                :columns="columns"
                :visible="visible"
                :rows="rows"
                :row-key="(row) => row.id"
                :row-href="(row) => `/rewards/${row.id}`"
                :sort="sort"
                :filters="filters"
                @sort="(next: LedgerSort) => (sort = next)"
                @filter="filterBy"
            >
                <template #cell-name="{ row, value }">
                    <Link :href="`/rewards/${row.id}`" class="seg-name" :data-test="`reward-${row.id}`">
                        <span class="id-tile id-tile--vch" aria-hidden="true"><IconTicket /></span>
                        <b>{{ value }}</b>
                    </Link>
                </template>

                <template #cell-voucher="{ value }">
                    <span :title="value">{{ value }}</span>
                </template>

                <template #cell-tiers="{ row, value }">
                    <span :title="value" :data-test="`reward-${row.id}-tiers`">{{ value }}</span>
                </template>

                <template #cell-terms="{ value }">
                    <span :title="value">{{ value }}</span>
                </template>

                <!-- A Running one Members still cannot claim (sold out, or for no current Tier) says why on hover. -->
                <template #cell-status="{ row, value }">
                    <span class="status-chip" :class="voucherStageTone(stageOf(row))" :title="rewardState(row) ?? undefined" :data-test="`reward-${row.id}-status`">{{ value }}</span>
                </template>

                <template #empty>
                    <span data-test="no-rewards">{{ __('No vouchers match this search or these filters.') }}</span>
                </template>
            </ListTable>
        </Panel>
    </CdpLayout>
</template>
