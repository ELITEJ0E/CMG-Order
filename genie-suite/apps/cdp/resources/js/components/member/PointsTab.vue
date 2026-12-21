<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Panel from '@/components/page/Panel.vue';
import SortTh from '@/components/page/SortTh.vue';
import { useTableSort } from '@/components/page/tableSort';
import { __, formatMoney, formatNumber, formatShortDate, formatShortDateTime } from '@/i18n';
import { orderChannelLabel, pointKindLabel } from '@/loyalty';
import { offerSourceLabel, walletStatusLabel } from '@/members';
import type { LoyaltyChannel, MemberPoints, PointsUse, WalletCopy } from '@/types/cdp';

/**
 * A Member's Points tab (prototype v1.1 `member.html`): the Points Ledger added up, each staff adjustment on its own
 * line, and what they used their points and Vouchers on. Points History and the Wallet follow, which v1.1 has not
 * (a call of W14a: the ledger's entries are the record of truth, and the Wallet holds the Vouchers given to them).
 */
const props = defineProps<{
    points: MemberPoints;
    /** The latest copies in their Wallet, with the total (D3). */
    wallet: { total: number; latest: WalletCopy[] };
    /** The Tenant has the Mobile App: v1.1 names the used list "Points and Vouchers Used", else "Points Used". */
    mobileApp: boolean;
    /** The business day (`Y-m-d`): a date in its year is written without the year. */
    asOf?: string;
}>();

const dash = '—';
/** Every date as the CDP's short date (v1.1), a moment with its time. */
const shortDate = (value: string): string => formatShortDate(value, props.asOf);
const shortDateTime = (value: string): string => formatShortDateTime(value, props.asOf);

/** The figure columns sort from their headers (v1.1 T12); newest first until then. */
const entrySort = useTableSort(() => props.points.entries.latest, { points: (entry) => entry.points, balance: (entry) => entry.balanceAfter });

function signed(points: number): string {
    return points > 0 ? `+${formatNumber(points)}` : formatNumber(points);
}

type LedgerLine = { key: string; label: string; detail?: string; points: number; always?: boolean };

/**
 * How the balance was arrived at (slice 15, D15; v1.1's Points Ledger): the entries added up by what each was, each
 * staff adjustment on its own line with its day. Earned on orders always shows; the other lines only when they moved
 * the balance. v1.1 has no opening balance, profile bonus, referral or given-back line: ours shows them when they exist.
 */
const reconciliation = computed((): LedgerLine[] => {
    const r = props.points.reconciliation;
    const adjustments = props.points.adjustments.map(
        (adjustment): LedgerLine => ({
            key: `adjusted-${adjustment.id}`,
            label: adjustment.by
                ? adjustment.note
                    ? __('Adjusted by :by: :reason', { by: adjustment.by, reason: adjustment.note })
                    : __('Adjusted by :by', { by: adjustment.by })
                : adjustment.note
                  ? __('Adjusted: :reason', { reason: adjustment.note })
                  : __('Adjusted'),
            detail: shortDate(adjustment.recordedAt),
            points: adjustment.points,
            always: true,
        }),
    );

    return [
        { key: 'opening', label: __('Opening Balance from the Previous System'), points: r.opening },
        {
            key: 'earned',
            label: r.earnedOrders === 1 ? __('Earned on 1 Order') : __('Earned on :count Orders', { count: formatNumber(r.earnedOrders) }),
            points: r.earned,
            always: true,
        },
        { key: 'takenBack', label: __('Taken Back by Refunds and Voids'), points: r.takenBack },
        { key: 'bonuses', label: __('Profile Bonuses from Campaigns and Automations'), points: r.bonuses },
        { key: 'referrals', label: __('Referral Rewards, Less Any Taken Back'), points: r.referrals },
        ...adjustments,
        { key: 'spentOnOrders', label: __('Spent as Cash off Orders'), points: r.spentOnOrders },
        { key: 'givenBack', label: __('Given Back When Those Orders Were Refunded or Voided'), points: r.givenBack },
        { key: 'spentOnRewards', label: __('Spent on Vouchers'), points: r.spentOnRewards },
        {
            key: 'expired',
            label: props.points.expiryMonths ? __('Expired after :months Months', { months: formatNumber(props.points.expiryMonths) }) : __('Expired'),
            points: r.expired,
        },
    ].filter((line) => line.always || line.points !== 0);
});

/** v1.1's What: "Points to cash (RM5.00 off)", or the Reward's or Voucher's name. */
function useWhat(use: PointsUse): string {
    if (use.kind === 'cash') {
        return use.cashOff === null ? __('Points to cash') : __('Points to cash (:amount off)', { amount: formatMoney(use.cashOff, 'MYR') });
    }

    return use.what ?? dash;
}

/** v1.1's "in the Mini Program, the app or at the counter": where the points they hold can be spent as cash. */
const spendWhere = computed((): string => {
    const where = (['mini_program', 'app', 'pos'] as LoyaltyChannel[]).filter((channel) => props.points.spendAsCashIn.includes(channel));
    const places = where.map((channel, index) =>
        channel === 'pos' ? __('at the counter') : index === 0 ? __('in :place', { place: placeName(channel) }) : placeName(channel),
    );

    return places.length > 1 ? __(':places or :last', { places: places.slice(0, -1).join(', '), last: places[places.length - 1] }) : (places[0] ?? '');
});

function placeName(channel: LoyaltyChannel): string {
    return channel === 'mini_program' ? __('the Mini Program') : __('the app');
}

const usedEmpty = computed((): string =>
    spendWhere.value
        ? __('This member holds :points points and can spend them as cash :where.', { points: formatNumber(props.points.balance), where: spendWhere.value })
        : __('This member holds :points points.', { points: formatNumber(props.points.balance) }),
);

const walletTone = (status: WalletCopy['status']): string => ({ held: 'is-held', paused: 'is-paused', used: 'is-used', expired: 'is-expired' })[status];
</script>

<template>
    <div class="flex flex-col gap-4">
        <p v-if="!points.enabled" class="text-(length:--fs-sm) text-(--ink3)" data-test="loyalty-off">
            {{ __('Loyalty is off for this Tenant: Members earn and spend no points. Balances are kept.') }}
        </p>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <Panel :title="__('Points Ledger')" :description="__('How Points Held was arrived at, all time')" data-test="points">
                <dl class="ledger-sum" data-test="points-reconciliation">
                    <div v-for="line in reconciliation" :key="line.key" :data-test="`reconciliation-${line.key}`">
                        <dt>
                            {{ line.label }}
                            <span v-if="line.detail" class="ledger-sum-detail">{{ line.detail }}</span>
                        </dt>
                        <dd :class="{ 'is-neg': line.points < 0 }">{{ signed(line.points) }}</dd>
                    </div>
                    <div class="ledger-sum-total" data-test="reconciliation-balance">
                        <dt>{{ __('Points Held') }}</dt>
                        <dd data-test="points-balance">{{ formatNumber(points.reconciliation.balance) }}</dd>
                    </div>
                </dl>
            </Panel>

            <Panel
                :title="mobileApp ? __('Points and Vouchers Used') : __('Points Used')"
                :description="
                    points.uses.total === 0
                        ? __('Nothing used yet')
                        : points.uses.total === 1
                          ? __('1 use, all time')
                          : __(':count uses, all time', { count: formatNumber(points.uses.total) })
                "
                data-test="points-used"
            >
                <p v-if="points.uses.total === 0" class="text-(length:--fs-md) text-(--ink2)" data-test="points-used-empty">{{ usedEmpty }}</p>
                <div v-else class="data-tbl-wrap">
                    <table class="data-tbl">
                        <thead>
                            <tr>
                                <th>{{ __('What') }}</th>
                                <th>{{ __('Date') }}</th>
                                <th>{{ __('Where') }}</th>
                                <th class="r">{{ __('Points') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="use in points.uses.latest" :key="use.id" :data-test="`points-use-${use.id}`">
                                <td class="font-semibold">{{ useWhat(use) }}</td>
                                <td class="whitespace-nowrap text-(--ink3)">{{ shortDate(use.date) }}</td>
                                <td class="text-(--ink3)">{{ use.channel ? orderChannelLabel(use.channel) : dash }}</td>
                                <td class="r">{{ use.points ? `−${formatNumber(use.points)}` : dash }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Panel>
        </div>

        <Panel :title="__('Points History')" :description="__('Every entry on their Points Ledger, newest first')">
            <p v-if="points.entries.total === 0" class="data-tbl-empty">{{ __('No points yet.') }}</p>
            <template v-else>
                <p v-if="points.entries.total > points.entries.latest.length" class="text-(length:--fs-sm) text-(--ink3)">
                    {{ __('The latest :shown of :total entries.', { shown: formatNumber(points.entries.latest.length), total: formatNumber(points.entries.total) }) }}
                </p>
                <div class="data-tbl-wrap">
                    <table class="data-tbl" data-test="points-history">
                        <thead>
                            <tr>
                                <th>{{ __('When') }}</th>
                                <th>{{ __('What') }}</th>
                                <th>{{ __('Order') }}</th>
                                <SortTh :sort="entrySort" column="points" class="r">{{ __('Points') }}</SortTh>
                                <SortTh :sort="entrySort" column="balance" class="r">{{ __('Balance') }}</SortTh>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="entry in entrySort.rows.value" :key="entry.id" :data-test="`point-entry-${entry.id}`">
                                <td>{{ shortDateTime(entry.recordedAt) }}</td>
                                <td>
                                    {{ pointKindLabel(entry.kind) }}
                                    <span v-if="entry.late" class="detail-chip ml-1">{{ __('Confirmed late') }}</span>
                                    <span v-if="entry.offer" class="data-tbl-detail">{{ __('From :name', { name: entry.offer }) }}</span>
                                    <span v-if="entry.by" class="data-tbl-detail">{{ __('By :user: :note', { user: entry.by, note: entry.note ?? '' }) }}</span>
                                </td>
                                <td>{{ entry.posOrderId ?? dash }}</td>
                                <td class="r" :class="{ 'ledger-neg': entry.points < 0 }">{{ signed(entry.points) }}</td>
                                <td class="r">{{ formatNumber(entry.balanceAfter) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </Panel>

        <Panel :title="__('Wallet')" :description="__('The Vouchers given to them, newest first: held, paused, used, or expired unused')" data-test="wallet">
            <p v-if="wallet.total === 0" class="data-tbl-empty">{{ __('No Vouchers yet.') }}</p>
            <template v-else>
                <p v-if="wallet.total > wallet.latest.length" class="text-(length:--fs-sm) text-(--ink3)">
                    {{ __('The latest :shown of :total.', { shown: formatNumber(wallet.latest.length), total: formatNumber(wallet.total) }) }}
                </p>
                <div class="data-tbl-wrap">
                    <table class="data-tbl">
                        <thead>
                            <tr>
                                <th>{{ __('Voucher') }}</th>
                                <th>{{ __('Status') }}</th>
                                <th>{{ __('From') }}</th>
                                <th>{{ __('Given') }}</th>
                                <th>{{ __('Used or valid until') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="copy in wallet.latest" :key="copy.id" :data-test="`wallet-copy-${copy.id}`">
                                <td class="font-semibold">{{ copy.voucher }}</td>
                                <td><span class="wallet-status" :class="walletTone(copy.status)">{{ walletStatusLabel(copy.status) }}</span></td>
                                <td>
                                    <Link v-if="copy.outreach" :href="copy.outreach.href" class="hover:underline">{{ copy.outreach.name }}</Link>
                                    <template v-else-if="copy.source">{{ copy.sourceName ?? offerSourceLabel(copy.source) }}</template>
                                    <template v-else>{{ dash }}</template>
                                    <span v-if="copy.source" class="data-tbl-detail">{{ offerSourceLabel(copy.source) }}</span>
                                </td>
                                <td>{{ shortDate(copy.issuedAt) }}</td>
                                <td>{{ copy.usedAt ? shortDate(copy.usedAt) : copy.validUntil ? shortDate(copy.validUntil) : dash }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </Panel>
    </div>
</template>
