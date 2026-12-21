<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import Panel from '@/components/page/Panel.vue';
import SortTh from '@/components/page/SortTh.vue';
import { useTableSort } from '@/components/page/tableSort';
import { __, formatMoney, formatNumber, formatShortDate } from '@/i18n';
import { referralChipClass, referralRewardText, referralStateDetail, referralTab, referralTabLabel, rewardOutcomeText } from '@/referrals';
import type { ReferralMember, ReferralRowData, ReferralSide, ReferralsPanelData } from '@/types/cdp';

/**
 * A Member's Referrals tab (CDP prototype v1.1 `member.html` `refPanel`, D5): their code and invites, then the friends
 * they referred, one line each (Friend, Status, Joined, First Order) with the figures in the caption; each friend opens
 * their own profile. With none, one card titled Referrals says why in one muted line. The Joined date leaves the row in
 * the slide-in. A friend named in the URL
 * (`?friend=`, from All Referrals) is marked and scrolled to.
 */
const props = defineProps<{
    referrals: ReferralsPanelData;
    /** The business day (`Y-m-d`): a date in its year is written without the year. */
    asOf?: string;
    /** They have used the app on a phone, so they can invite friends from Refer a Friend. */
    hasApp: boolean;
}>();

const dash = '—';
const shortDate = (value: string): string => formatShortDate(value, props.asOf);
/** An app account: a phone with the app, or a referral code or invite, which only the app makes. */
const inApp = computed(() => props.hasApp || props.referrals.code !== null || props.referrals.invites > 0);

/** First Order sorts by what it paid (v1.1 T12); the newest friend first until then. */
const friendSort = useTableSort(() => props.referrals.friends, { firstOrder: (row) => (row.firstOrderOn ? (row.firstOrderAmount ?? 0) : null) });
const friendId = Number(new URLSearchParams(window.location.search).get('friend')) || null;

const caption = computed(() => {
    const friends = props.referrals.friends;
    const rewarded = friends.filter((row) => row.state === 'rewarded').length;
    const sales = friends.reduce((sum, row) => sum + (row.state === 'rewarded' ? (row.firstOrderAmount ?? 0) : 0), 0);

    return __(':invites invited, :joined joined, :rewarded rewarded, :sales first order sales, all time', {
        invites: formatNumber(props.referrals.invites),
        joined: formatNumber(props.referrals.total),
        rewarded: formatNumber(rewarded),
        sales: formatMoney(sales, 'MYR'),
    });
});

function nameOf(member: ReferralMember): string {
    return member.anonymised ? __('Anonymised member') : (member.name ?? member.code);
}

function sideText(side: ReferralSide): string {
    if (side.kind === null) {
        return __('No reward');
    }

    const reward = referralRewardText({ kind: side.kind, voucher_id: side.voucherId, points: side.points }, props.referrals.voucherNames, props.referrals.pointsName);

    return side.outcome === 'given' ? reward : `${reward}: ${rewardOutcomeText(side.outcome)}`;
}

function rowTip(row: ReferralRowData): string {
    return [referralStateDetail(row), __('Referrer: :reward', { reward: sideText(row.referrerReward) }), __('New member: :reward', { reward: sideText(row.memberReward) })].join('. ');
}

onMounted(() => {
    if (friendId !== null) {
        document.querySelector(`[data-friend="${friendId}"]`)?.scrollIntoView({ block: 'center' });
    }
});
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="grid items-start gap-4 lg:grid-cols-2">
            <Panel :title="__('Refer a Friend')" :description="__('Their code in the Mobile App')" data-test="referral-code">
                <dl class="detail-facts">
                    <div>
                        <dt>{{ __('Referral code') }}</dt>
                        <dd data-test="member-referral-code">{{ referrals.code ?? __('Not made yet: made the first time they open Refer a Friend') }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('Invites sent') }}</dt>
                        <dd data-test="member-referral-invites">{{ formatNumber(referrals.invites) }}</dd>
                    </div>
                </dl>
            </Panel>

            <Panel v-if="referrals.referredBy" :title="__('Referred By')" :description="__('The code they joined with')" data-test="referred-by">
                <dl class="detail-facts">
                    <div>
                        <dt>{{ __('Referrer') }}</dt>
                        <dd>
                            <span v-if="referrals.referredBy.referrer.anonymised">{{ nameOf(referrals.referredBy.referrer) }}</span>
                            <Link v-else :href="`/members/${referrals.referredBy.referrer.id}?tab=referrals&friend=${referrals.referredBy.id}`" class="font-semibold hover:underline">{{ nameOf(referrals.referredBy.referrer) }}</Link>
                        </dd>
                    </div>
                    <div>
                        <dt>{{ __('Status') }}</dt>
                        <dd>
                            <span class="status-chip" :class="referralChipClass(referrals.referredBy.state)" :title="referralStateDetail(referrals.referredBy)">{{ referralTabLabel(referralTab(referrals.referredBy.state)) }}</span>
                            <span class="detail-facts-sub">{{ referralStateDetail(referrals.referredBy) }}</span>
                        </dd>
                    </div>
                    <div>
                        <dt>{{ __('Their reward') }}</dt>
                        <dd>{{ sideText(referrals.referredBy.memberReward) }}</dd>
                    </div>
                </dl>
            </Panel>
        </div>

        <Panel v-if="referrals.friends.length === 0" :title="__('Referrals')" data-test="referred-friends">
            <p class="text-(length:--fs-sm) text-(--ink3)" data-test="no-referrals">
                {{ inApp ? __('No referrals yet. Invites are sent from Refer a Friend in the Mobile App.') : __('This member has no app account, so they can\'t invite friends yet.') }}
            </p>
        </Panel>
        <Panel v-else :title="__('Friends They Referred')" :description="caption" data-test="referred-friends">
            <div class="data-tbl-wrap">
                <table class="data-tbl" data-test="friends">
                    <thead>
                        <tr>
                            <th>{{ __('Friend') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="embed-hide">{{ __('Joined') }}</th>
                            <SortTh :sort="friendSort" column="firstOrder" class="r">{{ __('First Order') }}</SortTh>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in friendSort.rows.value"
                            :key="row.id"
                            :data-friend="row.id"
                            :class="{ 'is-selected': row.id === friendId }"
                            :title="__('Joined :date', { date: shortDate(row.joinedOn) })"
                            :data-test="`friend-${row.id}`"
                        >
                            <td>
                                <span v-if="row.member.anonymised">{{ nameOf(row.member) }}</span>
                                <Link v-else :href="`/members/${row.member.id}`" class="font-semibold hover:underline">{{ nameOf(row.member) }}</Link>
                            </td>
                            <td>
                                <span class="status-chip" :class="referralChipClass(row.state)" :title="rowTip(row)">{{ referralTabLabel(referralTab(row.state)) }}</span>
                                <span class="data-tbl-detail">{{ referralStateDetail(row) }}</span>
                            </td>
                            <td class="embed-hide">{{ shortDate(row.joinedOn) }}</td>
                            <td class="r">
                                <template v-if="row.firstOrderOn">
                                    {{ formatMoney(row.firstOrderAmount ?? 0, 'MYR') }}
                                    <span class="data-tbl-detail">{{ shortDate(row.firstOrderOn) }}</span>
                                </template>
                                <template v-else>{{ dash }}</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="referrals.total > referrals.friends.length" class="data-tbl-empty">
                {{ __('The latest :shown of :total. All Referrals lists every one.', { shown: formatNumber(referrals.friends.length), total: formatNumber(referrals.total) }) }}
            </p>
        </Panel>
    </div>
</template>
