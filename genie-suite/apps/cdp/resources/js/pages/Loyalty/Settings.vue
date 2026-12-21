<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { IconX } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import { tierSwatch } from '@/analytics';
import CancelChangeDialog from '@/components/loyalty/CancelChangeDialog.vue';
import MembersSee from '@/components/loyalty/MembersSee.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import GoRow from '@/components/settings/GoRow.vue';
import SettingRow from '@/components/settings/SettingRow.vue';
import ViewSection from '@/components/settings/ViewSection.vue';
import { __, formatDate, formatDateTime, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { earnWhereText, expiryText, pointsAmount, programmeSettingLabel, qualifyingPointsText, relatedRewardRows, rulesOf, spendRateText, tierCountingText } from '@/loyalty';
import { referralSeeLines } from '@/referrals';
import type { LoyaltyRelated, LoyaltySettings, ProgrammeVersion, SharedProps, WaitingProgramme } from '@/types/cdp';

/**
 * Loyalty Rules (CDP prototype v1.1 `loyalty-settings.html`, Settings Rules S1 to S5): the programme read as its rules,
 * in view sections each with its scope line, nothing that looks tappable but is not. Points Settings and Tier Settings
 * each have a neutral Edit on the heading, opening their own edit page; Related Reward Pages are go-rows to where the
 * other rewards are set (Refer a Friend, Birthday Treat, Complete Your Profile, Points to Voucher), each saying what it
 * gives; What Members See is made from the rules, the referral programme's included. A change saved to start on a
 * later day (HITL 39) waits in its own section, with the day, what it changes and a way to cancel it, and What Members See shows the rules
 * now or from that day. History is the CDP's: every saved version, with the day it starts and whether it waits or
 * was cancelled.
 */
const props = defineProps<{
    programme: LoyaltySettings;
    waiting: WaitingProgramme | null;
    tierMembers: Record<string, number>;
    history: ProgrammeVersion[];
    /** Whether the Tenant has the Mobile App: without it, its channel and claiming vouchers are not shown (HITL 37). */
    mobileApp: boolean;
    /** The names of the Vouchers the tiers, the referral rules and the reward Automations give, by ID (HITL 40). */
    voucherNames: Record<string, string>;
    /** Related Reward Pages' data, with the Mobile App. */
    related: LoyaltyRelated | null;
}>();

const nav = computed(() => usePage<SharedProps>().props.nav);
const rules = computed(() => rulesOf(props.programme, props.mobileApp, props.voucherNames));

// What Members See: the rules now, or from the day the change waiting starts.
const seeing = ref<'now' | 'waiting'>('now');
const seenRules = computed(() => (seeing.value === 'waiting' && props.waiting ? rulesOf(props.waiting.programme, props.mobileApp, props.voucherNames) : rules.value));
const seeOptions = computed(() =>
    props.waiting
        ? [
              { value: 'now', label: __('Now') },
              { value: 'waiting', label: __('From :day', { day: formatDate(props.waiting.startsOn) }) },
          ]
        : [],
);
const cancelling = ref(false);

function versionWhen(version: ProgrammeVersion): string {
    const by = version.by ?? __('a former user');

    switch (version.status) {
        case 'waiting':
            return __('Starts :day, saved by :user', { day: formatDate(version.startsOn), user: by });
        case 'cancelled':
            return __('Cancelled, was to start :day; saved by :user', { day: formatDate(version.startsOn), user: by });
        default:
            return __(':at by :user', { at: formatDateTime(version.at), user: by });
    }
}

const pointsName = computed(() => ({ one: props.programme.points_name_one, many: props.programme.points_name_many }));

/** Related Reward Pages' rows, each as the page may show it, and What Members See's referral lines. */
const relatedRows = computed(() => (props.related ? relatedRewardRows(props.related, props.voucherNames, pointsName.value, nav.value) : []));
const referralLines = computed(() => (props.related && nav.value.referrals ? referralSeeLines(props.related.referrals, props.voucherNames, pointsName.value) : []));

function onOff(on: boolean): string {
    return on ? __('On') : __('Off');
}

function tierStart(index: number): string {
    return index === 0 ? __('From the first order') : qualifyingPointsText(props.programme.tiers[index].from_points);
}
</script>

<template>
    <CdpLayout :title="__('Loyalty Rules')">
        <div class="@container">
            <div class="bld bld--rules">
                <div class="vstack min-w-0">
                    <ViewSection v-if="waiting" :title="__('Change Waiting to Start')" :scope="__('Saved to start on a later day.')" data-test="waiting-change">
                        <template #action>
                            <button type="button" class="page-btn page-btn--sec page-btn--sm" data-test="cancel-change" @click="cancelling = true"><IconX :size="13" />{{ __('Cancel the Change') }}</button>
                        </template>
                        <SettingRow
                            :label="__('Changes Start')"
                            :desc="__('Changes :settings. Saved by :user.', { settings: waiting.changed.map(programmeSettingLabel).join(', '), user: waiting.by ?? __('a former user') })"
                        >
                            <span data-test="waiting-starts-on">{{ formatDate(waiting.startsOn) }}</span>
                        </SettingRow>
                        <CancelChangeDialog v-model:open="cancelling" :starts-on="waiting.startsOn" />
                    </ViewSection>

                    <ViewSection :title="__('Points Settings')" :scope="__('How members earn and spend points, at every outlet.')" data-test="points-settings">
                        <template #action>
                            <Link href="/loyalty/edit/points" class="page-btn page-btn--sec page-btn--sm" :aria-label="__('Edit Points Settings')" data-test="edit-points">{{ __('Edit') }}</Link>
                        </template>
                        <SettingRow :label="__('Loyalty Programme')" :desc="programme.enabled ? undefined : __('Loyalty is off: no points are earned or spent, and tiers are not reviewed')">
                            <span class="status-chip" :class="programme.enabled ? 'status-chip--good' : 'status-chip--muted'" data-test="loyalty-enabled">{{ onOff(programme.enabled) }}</span>
                        </SettingRow>
                        <SettingRow :label="__('Name for Points')">
                            <span data-test="points-name">{{ __('":one" / ":many"', { one: programme.points_name_one, many: programme.points_name_many }) }}</span>
                        </SettingRow>
                        <SettingRow :label="__('Points Expire After')">
                            <span data-test="expiry">{{ expiryText(programme.expiry_months) }}</span>
                        </SettingRow>
                        <SettingRow :label="__('Earn Points on Spend')">
                            <template v-if="programme.earn_on" #desc>
                                <div class="mac-row-d" data-test="earn-where">{{ earnWhereText(rules) }}</div>
                            </template>
                            <span class="status-chip" :class="programme.earn_on ? 'status-chip--good' : 'status-chip--muted'" data-test="earn-on">{{ onOff(programme.earn_on) }}</span>
                        </SettingRow>
                        <SettingRow :label="__('Spend Points for Amount Off')">
                            <template v-if="programme.points_to_cash" #desc>
                                <div class="mac-row-d" data-test="spend-where">{{ spendRateText(rules) }}</div>
                            </template>
                            <span class="status-chip" :class="programme.points_to_cash ? 'status-chip--good' : 'status-chip--muted'" data-test="points-to-cash">{{ onOff(programme.points_to_cash) }}</span>
                        </SettingRow>
                        <SettingRow v-if="mobileApp" :label="__('Claim Vouchers with Points')">
                            <span class="status-chip" :class="programme.points_to_voucher ? 'status-chip--good' : 'status-chip--muted'" data-test="points-to-voucher">{{ onOff(programme.points_to_voucher) }}</span>
                        </SettingRow>
                    </ViewSection>

                    <ViewSection :title="__('Tier Settings')" :scope="__('How members reach, keep and lose each tier.')" data-test="tier-settings">
                        <template #action>
                            <Link href="/loyalty/edit/tiers" class="page-btn page-btn--sec page-btn--sm" :aria-label="__('Edit Tier Settings')" data-test="edit-tiers">{{ __('Edit') }}</Link>
                        </template>
                        <SettingRow
                            v-for="(tier, index) in programme.tiers"
                            :key="tier.code"
                            :label="tier.name"
                            :desc="__(':start, :members', { start: tierStart(index), members: __(':count members', { count: formatNumber(tierMembers[tier.code] ?? 0) }) })"
                            :data-test="`tier-${tier.code}`"
                        >
                            <template #label>
                                <div class="min-w-0">
                                    <div class="mac-row-k"><i class="swatch" :style="{ background: tierSwatch(index) }" aria-hidden="true" />{{ tier.name }}</div>
                                    <div class="mac-row-d">{{ __(':start, :members', { start: tierStart(index), members: __(':count members', { count: formatNumber(tierMembers[tier.code] ?? 0) }) }) }}</div>
                                </div>
                            </template>
                            <span :data-test="`tier-${tier.code}-terms`">{{ __(':times× earn, :perk', { times: pointsAmount(tier.multiplier_bp / 10000), perk: tier.perk || __('Base benefits') }) }}</span>
                        </SettingRow>
                        <SettingRow :label="__('How Tiers Are Counted')">
                            <span data-test="tier-counting">{{ tierCountingText(rules) }}</span>
                        </SettingRow>
                    </ViewSection>

                    <ViewSection v-if="relatedRows.length" :title="__('Related Reward Pages')" :scope="__('Rewards set on their own pages.')" data-test="related-pages">
                        <GoRow v-for="row in relatedRows" :key="row.key" :href="row.href" :label="row.label" :desc="row.desc" :value="row.value" :to="row.to" :data-test="`${row.key}-link`" />
                    </ViewSection>

                    <ViewSection :title="__('History')" :scope="__('Every saved version, and the day it starts.')" data-test="loyalty-history">
                        <SettingRow v-if="history.length === 0" :label="__('Not Saved Yet')" :desc="__('These are the default settings, and loyalty is off.')" />
                        <SettingRow
                            v-for="version in history"
                            :key="version.version"
                            :label="__('Version :version', { version: version.version })"
                            :desc="version.changed.map(programmeSettingLabel).join(', ')"
                            :data-test="`version-${version.version}`"
                        >
                            <span class="font-medium" :data-status="version.status">{{ versionWhen(version) }}</span>
                        </SettingRow>
                    </ViewSection>
                </div>

                <aside class="bld-sum">
                    <SegmentedSwitch v-if="waiting" v-model="seeing" :options="seeOptions" :aria-label="__('Rules')" data-test="see-when" />
                    <MembersSee :rules="seenRules" :more="referralLines" />
                </aside>
            </div>
        </div>
    </CdpLayout>
</template>
