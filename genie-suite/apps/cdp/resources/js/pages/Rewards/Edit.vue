<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { IconAlertCircle, IconGift } from '@tabler/icons-vue';
import { computed } from 'vue';
import AffixInput from '@/components/form/AffixInput.vue';
import BuilderBar from '@/components/form/BuilderBar.vue';
import DateField from '@/components/form/DateField.vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import PresetNumber from '@/components/form/PresetNumber.vue';
import SwitchCard from '@/components/form/SwitchCard.vue';
import type { DropdownOption } from '@/components/form/types';
import Panel from '@/components/page/Panel.vue';
import { __, formatDate, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { rememberedLink } from '@/periodScope';
import type { OfferableVoucher, ProgrammeTierOption, RewardDetails } from '@/types/cdp';
import { useUnsaved } from '@/unsaved';
import { malaysianToday, rewardStage, rewardState, termsText, voucherStageLabel, voucherStageTone } from '@/vouchers';

/**
 * A Reward, new or changed (Points-to-voucher's Add Claimable Voucher; the CDP hi-fi v1.0 voucher builder's "Redeem with
 * points"): on the form kit, the Voucher it gives, its price in points, its name and description in the shop, who can
 * redeem it, and whether it is offered; a summary beside it, with what it has done so far once saved. The prototype sets
 * the price on the Voucher itself; the CDP offers a Voucher as a Reward, so one Voucher can have a price per Tier (D7).
 * A saved Reward keeps its Voucher.
 */
const props = defineProps<{ reward: RewardDetails | null; vouchers: OfferableVoucher[]; tiers: ProgrammeTierOption[] }>();

// Codes the programme no longer has are dropped here, and the form says so: saving keeps current Tiers only (13e, D9).
const removedTiers = (props.reward?.tiers ?? []).filter((tier) => tier.name === null).map((tier) => tier.code);

const form = useForm({
    voucher_id: null as number | null,
    points: props.reward ? String(props.reward.points) : '',
    name: props.reward?.name ?? '',
    description: props.reward?.description ?? '',
    active: props.reward?.active ?? true,
    limited: props.reward?.tiers != null,
    tiers: (props.reward?.tiers ?? []).filter((tier) => tier.name !== null).map((tier) => tier.code),
    // HITL 45: '' for Unlimited, and for the Voucher's own last day.
    redemptions_per_member: props.reward?.redemptionsPerMember == null ? '' : String(props.reward.redemptionsPerMember),
    redeem_until: props.reward?.redeemUntil ?? '',
});

const voucherOptions = computed<DropdownOption<number>[]>(() => props.vouchers.map((voucher) => ({ value: voucher.id, label: voucher.name })));

/** The Dropdown holds a number; none is chosen yet on a new Reward. */
const voucherChoice = computed<number>({
    get: () => form.voucher_id ?? 0,
    set: (id) => (form.voucher_id = id),
});

const chosen = computed(() => props.vouchers.find((voucher) => voucher.id === form.voucher_id) ?? null);
const terms = computed(() => props.reward?.voucher.terms ?? chosen.value?.terms ?? null);
const noVoucher = computed(() => props.reward === null && props.vouchers.length === 0);
/** The last day to redeem can be no later than the Voucher's own. */
const voucherLastDay = computed(() => terms.value?.valid_until ?? null);

const back = computed(() => rememberedLink('/rewards'));
const { state: saveState, label: saveStateText } = useUnsaved(() => form.isDirty, { isNew: () => props.reward === null });

const tiersError = computed(() => {
    const errors = form.errors as Record<string, string | undefined>;

    return errors.tiers ?? Object.entries(errors).find(([field]) => field.startsWith('tiers.'))?.[1];
});

function toggleTier(code: string): void {
    form.tiers = form.tiers.includes(code) ? form.tiers.filter((tier) => tier !== code) : [...form.tiers, code];
}

const whoText = computed(() => {
    if (!form.limited) {
        return __('Every Member');
    }

    const names = props.tiers.filter((tier) => form.tiers.includes(tier.code)).map((tier) => tier.name);

    return names.length > 0 ? names.join(', ') : null;
});

const summary = computed<[string, string | null][]>(() => [
    [__('Voucher'), props.reward?.voucher.name ?? chosen.value?.name ?? null],
    [__('Offer'), terms.value ? termsText(terms.value) : null],
    [__('Points to Redeem'), Number(form.points) >= 1 ? __(':points points', { points: formatNumber(Number(form.points)) }) : null],
    [__('Redemptions per Member'), form.redemptions_per_member === '' ? __('Unlimited') : form.redemptions_per_member],
    [__('Last Day to Redeem'), form.redeem_until === '' ? __('The Voucher\'s last day') : formatDate(form.redeem_until)],
    [__('Who Can Redeem It'), whoText.value],
    [__('In the App'), form.active ? __('Offered') : __('Not offered')],
]);

/** A saved Reward's stage in the save bar, as Points-to-voucher's list shows it. */
const stage = computed(() => (props.reward ? rewardStage(props.reward, malaysianToday()) : null));

/** Why a saved Reward is not in the shop now, as it was last saved. */
const offReason = computed(() => (props.reward ? rewardState(props.reward) : null));

const results = computed<[string, string, string][]>(() =>
    props.reward
        ? [
              [__('Redemptions'), formatNumber(props.reward.counts.exchanged), 'reward-exchanged'],
              [__('Used'), formatNumber(props.reward.counts.used), 'reward-used'],
              [__('Points Spent'), formatNumber(props.reward.counts.spent), 'reward-spent'],
          ]
        : [],
);

function save(): void {
    // Sent in the programme's order, lowest Tier first.
    const data = form.transform(({ limited, tiers, redemptions_per_member, redeem_until, ...rest }) => ({
        ...rest,
        redemptions_per_member: redemptions_per_member === '' ? null : redemptions_per_member,
        redeem_until: redeem_until === '' ? null : redeem_until,
        tiers: limited ? props.tiers.map((tier) => tier.code).filter((code) => tiers.includes(code)) : null,
    }));

    if (props.reward) {
        data.put(`/rewards/${props.reward.id}`, { preserveScroll: true });
    } else {
        data.post('/rewards');
    }
}
</script>

<template>
    <CdpLayout :title="reward ? reward.name : __('Add Claimable Voucher')" :back-href="back" :trail="{ list: __('Points-to-voucher'), href: '/rewards', kind: __('Claimable Voucher'), tile: 'grey', icon: IconGift }">
        <BuilderBar>
            <template #left>
                <span class="id-tile id-tile--grey" aria-hidden="true"><IconGift /></span>
                <b class="bbar-name" data-test="bar-name">{{ reward?.name ?? (form.name || __('New Claimable Voucher')) }}</b>
                <span v-if="stage" class="bbar-meta">
                    <span class="status-chip" :class="voucherStageTone(stage)" data-test="bar-stage">{{ voucherStageLabel(stage) }}</span>
                </span>
            </template>
            <span class="save-state" :data-state="saveState" data-test="save-state">{{ saveStateText }}</span>
            <Link :href="back" class="page-btn page-btn--sec page-btn--sm" data-test="cancel">{{ __('Cancel') }}</Link>
            <button type="submit" form="reward-form" class="page-btn page-btn--sm" :disabled="form.processing || noVoucher" data-test="save-reward">
                {{ reward ? __('Apply Changes') : __('Save') }}
            </button>
        </BuilderBar>

        <div class="@container">
            <div class="bld">
                <div class="bld-work">
                    <Panel panel-class="list-card form-card">
                        <form id="reward-form" data-test="reward-form" @submit.prevent="save">
                            <FormSection :title="__('Voucher')" :description="__('What a Member gets: a copy of it goes in their Wallet, on its terms.')">
                                <template v-if="reward">
                                    <p class="text-(length:--fs-sm)">
                                        <Link :href="rememberedLink(`/vouchers/${reward.voucher.id}`)" class="font-semibold text-(--ink) hover:underline" data-test="reward-voucher">{{ reward.voucher.name }}</Link>
                                    </p>
                                    <p class="fld-hint">{{ __('A saved Reward keeps its Voucher. To offer another, add a Reward for it.') }}</p>
                                </template>
                                <p v-else-if="noVoucher" class="form-note form-note--in" data-test="no-offerable-vouchers">
                                    <IconAlertCircle aria-hidden="true" />
                                    <span>{{ __('No Voucher can still be issued. Create a Voucher first, then offer it here.') }}</span>
                                </p>
                                <FormField v-else :label="__('Voucher')" :error="form.errors.voucher_id">
                                    <Dropdown
                                        id="voucher"
                                        v-model="voucherChoice"
                                        :options="voucherOptions"
                                        :placeholder="__('Choose a Voucher')"
                                        :aria-label="__('Voucher')"
                                        :searchable="vouchers.length > 8"
                                        :invalid="!!form.errors.voucher_id"
                                        test-id="reward-voucher-select"
                                    />
                                </FormField>
                                <p v-if="terms" class="fld-hint" data-test="reward-terms">{{ termsText(terms) }}</p>
                            </FormSection>

                            <FormSection
                                :title="__('Redeem with Points')"
                                :description="__('Members spend points in the mobile app to claim a copy. Points spent are not given back, even if the copy is never used.')"
                            >
                                <FormField :label="__('Points to Redeem')" for="points" :error="form.errors.points">
                                    <AffixInput id="points" v-model="form.points" :suffix="__('points')" min="1" step="1" :invalid="!!form.errors.points" class="w-48" data-test="reward-points" />
                                </FormField>
                                <FormField :label="__('Redemptions per Member')" :error="form.errors.redemptions_per_member">
                                    <PresetNumber
                                        v-model="form.redemptions_per_member"
                                        :unit="__('redemptions')"
                                        :label="__('Redemptions per Member')"
                                        :invalid="!!form.errors.redemptions_per_member"
                                        test-id="reward-per-member"
                                    />
                                </FormField>
                                <FormField :label="__('Last Day to Redeem')" for="redeem_until" optional :error="form.errors.redeem_until">
                                    <DateField id="redeem_until" :label="__('Last Day to Redeem')" v-model="form.redeem_until" :max="voucherLastDay" :aria-invalid="!!form.errors.redeem_until || undefined" data-test="reward-redeem-until" />
                                </FormField>
                                <p class="fld-hint">{{ __('Unlimited: as often as their points allow, up to the Voucher\'s cap per Member. Left empty, it can be redeemed until the Voucher\'s last day. Spending points never lowers a Member\'s tier: tiers count money spent.') }}</p>
                            </FormSection>

                            <FormSection :title="__('In the App')" :description="__('How the reward shop shows it. Left empty, the Voucher\'s own name and description.')">
                                <FormField :label="__('Name')" for="name" optional :error="form.errors.name">
                                    <input
                                        id="name"
                                        v-model="form.name"
                                        class="inp"
                                        maxlength="100"
                                        autocomplete="off"
                                        :placeholder="reward?.voucher.name ?? chosen?.name ?? __('The Voucher\'s name')"
                                        :aria-invalid="!!form.errors.name || undefined"
                                        data-test="reward-name"
                                    />
                                </FormField>
                                <FormField :label="__('Description')" for="description" optional :error="form.errors.description">
                                    <textarea
                                        id="description"
                                        v-model="form.description"
                                        class="inp inp--area"
                                        rows="3"
                                        maxlength="500"
                                        :placeholder="chosen?.description ?? __('The Voucher\'s description')"
                                        :aria-invalid="!!form.errors.description || undefined"
                                        data-test="reward-description"
                                    />
                                </FormField>
                                <SwitchCard
                                    v-model="form.active"
                                    :title="__('Offered in the App')"
                                    :description="__('Off, it leaves the shop; copies Members hold already stay theirs.')"
                                    test-id="reward-active"
                                />
                            </FormSection>

                            <FormSection
                                :title="__('Who Can Redeem It')"
                                :description="__('To charge a Tier less, offer the same Voucher as another Reward. A Member who can redeem both sees both, cheapest first.')"
                            >
                                <div class="ogrid" role="radiogroup" :aria-label="__('Who Can Redeem It')">
                                    <label class="ochip" :class="{ on: !form.limited }" data-test="reward-every-member">
                                        <input v-model="form.limited" type="radio" name="who" :value="false" class="sr-only" />
                                        <span class="ochip-top"><b>{{ __('Every Member') }}</b><i class="ochip-rad" aria-hidden="true" /></span>
                                        <span>{{ __('Any Member of the loyalty programme.') }}</span>
                                    </label>
                                    <label class="ochip" :class="{ on: form.limited }" data-test="reward-some-tiers">
                                        <input v-model="form.limited" type="radio" name="who" :value="true" class="sr-only" />
                                        <span class="ochip-top"><b>{{ __('Only These Tiers') }}</b><i class="ochip-rad" aria-hidden="true" /></span>
                                        <span>{{ __('Members in the Tiers you choose.') }}</span>
                                    </label>
                                </div>
                                <FormField v-if="form.limited" :label="__('Tiers')" :error="tiersError">
                                    <div class="chks">
                                        <label v-for="tier in tiers" :key="tier.code" class="chk">
                                            <input type="checkbox" :checked="form.tiers.includes(tier.code)" :data-test="`reward-tier-${tier.code}`" @change="toggleTier(tier.code)" />{{ tier.name }}
                                        </label>
                                    </div>
                                </FormField>
                                <p v-if="removedTiers.length > 0" class="fld-hint" data-test="reward-removed-tiers">
                                    {{ __('No longer in the loyalty programme, so left out when you save: :codes', { codes: removedTiers.join(', ') }) }}
                                </p>
                            </FormSection>
                        </form>
                    </Panel>
                </div>

                <aside class="bld-sum">
                    <Panel :title="__('Summary')" panel-class="side-card" level="h3" :description="form.name || reward?.voucher.name || chosen?.name || __('Untitled reward')" data-test="summary">
                        <dl class="bs-rows">
                            <div v-for="[key, value] in summary" :key="key">
                                <dt>{{ key }}</dt>
                                <dd :class="{ 'font-normal! text-(--ink3)': value === null }">{{ value ?? __('Not set') }}</dd>
                            </div>
                        </dl>
                        <p v-if="offReason" class="bs-note" data-test="reward-state">{{ __('Not in the shop now: :reason', { reason: offReason }) }}</p>
                    </Panel>

                    <Panel v-if="reward" :title="__('So Far')" data-test="reward-results">
                        <dl class="bs-rows">
                            <div v-for="[key, value, test] in results" :key="key">
                                <dt>{{ key }}</dt>
                                <dd class="tabular-nums" :data-test="test">{{ value }}</dd>
                            </div>
                        </dl>
                    </Panel>
                </aside>
            </div>
        </div>
    </CdpLayout>
</template>
