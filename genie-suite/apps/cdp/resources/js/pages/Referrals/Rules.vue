<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { router, useForm } from '@inertiajs/vue3';
import { IconAlertTriangle } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import AffixInput from '@/components/form/AffixInput.vue';
import ChoiceChips from '@/components/form/ChoiceChips.vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import PresetNumber from '@/components/form/PresetNumber.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import ReferralMembersSee from '@/components/referrals/ReferralMembersSee.vue';
import SettingRow from '@/components/settings/SettingRow.vue';
import SettingSwitch from '@/components/settings/SettingSwitch.vue';
import ViewSection from '@/components/settings/ViewSection.vue';
import { __ } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { REFERRAL_CHECKS, pointsWhileLoyaltyOffText, qualifyingOrderText, referralCheckLabel, referralRewardText, whoCanReferText } from '@/referrals';
import { switchToast } from '@/toasts';
import type { ReferralRewardRule, ReferralRulesData } from '@/types/cdp';

/**
 * Referral Rules (CDP prototype v1.1 `referral-rules.html`, D5; Settings Rules S1 to S5, S7, S11, S14): the programme read
 * as its rules, in view sections each with its scope line. Referral Programme is always shown: its switch acts at once,
 * with Undo. On, Who Qualifies, Rewards and Limits follow, each with a neutral Edit on its heading for staff who
 * configure loyalty, opening a dialog that saves in place with Undo. A reward row states the reward, or No Reward: only
 * the programme's switch carries a state. What Members See is made from the rules.
 */
const props = defineProps<{
    rules: ReferralRulesData;
    tiers: { code: string; name: string }[];
    pointsName: { one: string; many: string };
    /** Off, a points reward is not credited: it waits pointsWaitDays, then is not given. */
    loyaltyOn: boolean;
    pointsWaitDays: number;
    voucherNames: Record<string, string>;
    /** Whether staff have saved rules yet. */
    saved: boolean;
    canEdit: boolean;
    /** The Vouchers a reward may be, with why a chosen one can't be given now; empty for those who only read. */
    vouchers: { id: number; name: string; problem: string | null }[];
    limits: { minOrder: number; withinDays: number; points: number; yearlyCap: number };
}>();

type Side = 'referrer' | 'member';
type Section = 'who' | 'rewards' | 'limits';
type Kind = 'voucher' | 'points' | 'none';

function reward(side: Side): string {
    return referralRewardText(props.rules[`${side}_reward`], props.voucherNames, props.pointsName);
}

/** The switch saves at once; its toast's Undo saves it back, without a toast of its own. */
function setProgramme(enabled: boolean, toast = true): void {
    router.put('/referrals/rules/programme', { enabled }, {
        preserveScroll: true,
        onSuccess: () => toast && switchToast(__('Referral programme'), enabled, () => setProgramme(!enabled, false)),
    });
}

// ---- The dialogs: each opens on the rules as saved and sends its own section.

const unitTitle = computed(() => props.pointsName.many.charAt(0).toUpperCase() + props.pointsName.many.slice(1));
const firstVoucher = computed(() => props.vouchers.find((voucher) => voucher.problem === null)?.id.toString() ?? '');

function sideOf(rule: ReferralRewardRule | null) {
    return {
        kind: (rule === null ? 'none' : rule.kind) as Kind,
        voucher: rule?.voucher_id != null ? String(rule.voucher_id) : firstVoucher.value,
        points: String(rule?.points ?? 200),
    };
}

const form = useForm({
    min_tier: '',
    // In ringgit as typed; '0' is No minimum.
    min_order: '0',
    // '' is Unlimited.
    within_days: '',
    referrer: sideOf(null),
    member: sideOf(null),
    yearly_cap: '',
    checks: [] as string[],
});

const editing = ref<Section | null>(null);

function edit(section: Section): void {
    form.defaults({
        min_tier: props.rules.min_tier ?? '',
        min_order: String(props.rules.min_order / 100),
        within_days: props.rules.within_days === null ? '' : String(props.rules.within_days),
        referrer: sideOf(props.rules.referrer_reward),
        member: sideOf(props.rules.member_reward),
        yearly_cap: String(props.rules.yearly_cap),
        checks: [...props.rules.checks],
    });
    form.reset();
    form.clearErrors();
    editing.value = section;
}

/**
 * A whole number as typed, or what was typed when it is not one, for the server to refuse. A number input's v-model
 * hands back a number once something is typed, whatever the model's type says, so both are read.
 */
function whole(value: string | number, by = 1): number | string {
    const text = String(value).trim();
    const number = Number(text);

    return text === '' || Number.isNaN(number) ? text : Math.round(number * by);
}

function rewardOf(side: Side): { kind: string; voucher_id: number | null; points: number | string | null } | null {
    const chosen = form[side];

    if (chosen.kind === 'none') {
        return null;
    }

    return chosen.kind === 'voucher' ? { kind: 'voucher', voucher_id: chosen.voucher === '' ? null : Number(chosen.voucher), points: null } : { kind: 'points', voucher_id: null, points: whole(chosen.points) };
}

function save(): void {
    const section = editing.value;

    if (section === null) {
        return;
    }

    form.transform((data) => {
        switch (section) {
            case 'who':
                return { min_tier: data.min_tier === '' ? null : data.min_tier, min_order: whole(data.min_order, 100), within_days: data.within_days === '' ? null : whole(data.within_days) };
            case 'rewards':
                return { referrer_reward: rewardOf('referrer'), member_reward: rewardOf('member') };
            default:
                return { yearly_cap: whole(data.yearly_cap), checks: data.checks };
        }
    }).put(`/referrals/rules/${section}`, { preserveScroll: true, onSuccess: () => (editing.value = null) });
}

function error(...keys: string[]): string | undefined {
    const errors = form.errors as Record<string, string | undefined>;

    return keys.map((key) => errors[key]).find(Boolean);
}

const TITLES = computed<Record<Section, string>>(() => ({ who: __('Edit Who Qualifies'), rewards: __('Edit Rewards'), limits: __('Edit Limits') }));

/** Who can refer, each tier's line saying who that is (v1.1: "Members at Gold, Platinum"). */
const tierOptions = computed(() =>
    props.tiers.map((tier, index) => ({
        value: index === 0 ? '' : tier.code,
        label: whoCanReferText(index === 0 ? null : tier.code, props.tiers),
        sub: index === 0 ? __('Every Mobile App member can refer') : __('Members at :tiers', { tiers: props.tiers.slice(index).map((each) => each.name).join(', ') }),
    })),
);

const kindOptions = computed(() => [
    { value: 'voucher', label: __('Voucher') },
    { value: 'points', label: unitTitle.value },
    { value: 'none', label: __('No Reward') },
]);
const voucherOptions = computed(() => props.vouchers.map((voucher) => ({ value: String(voucher.id), label: voucher.name })));
const checkOptions = computed(() => REFERRAL_CHECKS.map((check) => ({ value: check, label: referralCheckLabel(check) })));

/** Each side: its row on the page, and its choice in Edit Rewards. */
const sides = computed<{ side: Side; label: string; title: string }[]>(() => [
    { side: 'referrer', label: __('Referrer'), title: __('Referrer Gets a Reward') },
    { side: 'member', label: __('New Member'), title: __('New Member Gets a Reward') },
]);

function voucherProblem(side: Side): string | null {
    const problem = props.vouchers.find((voucher) => String(voucher.id) === form[side].voucher)?.problem;

    return problem ? __('Can\'t be given now: :problem It is tried again each day for a week.', { problem }) : null;
}
</script>

<template>
    <CdpLayout :title="__('Referral Rules')">
        <div class="@container">
            <div class="bld bld--rules">
                <div class="vstack min-w-0">
                    <ViewSection :title="__('Referral Programme')" :scope="__('Members invite friends from the Mobile App.')" data-test="referral-programme">
                        <SettingRow :label="__('Members Can Refer Friends')" :desc="rules.enabled ? undefined : __('Members cannot send invites. Saved rules are kept.')">
                            <SettingSwitch :model-value="rules.enabled" :name="__('Referral programme')" :disabled="!canEdit" data-test="referrals-enabled" @update:model-value="(on: boolean) => setProgramme(on)" />
                        </SettingRow>
                    </ViewSection>

                    <template v-if="rules.enabled">
                        <ViewSection :title="__('Who Qualifies')" :scope="__('Who can refer, and the first order that counts.')" data-test="who-qualifies">
                            <template v-if="canEdit" #action>
                                <button type="button" class="page-btn page-btn--sec page-btn--sm" :aria-label="__('Edit Who Qualifies')" data-test="edit-who" @click="edit('who')">{{ __('Edit') }}</button>
                            </template>
                            <SettingRow :label="__('Who Can Refer')">
                                <span data-test="who-can-refer">{{ whoCanReferText(rules.min_tier, tiers) }}</span>
                            </SettingRow>
                            <SettingRow :label="__('Qualifying First Order')" :desc="__('After refunds, from the day the friend joins.')">
                                <span data-test="qualifying-order">{{ qualifyingOrderText(rules.min_order, rules.within_days) }}</span>
                            </SettingRow>
                        </ViewSection>

                        <ViewSection :title="__('Rewards')" :scope="__('What each side gets once the first order counts.')" data-test="rewards">
                            <template v-if="canEdit" #action>
                                <button type="button" class="page-btn page-btn--sec page-btn--sm" :aria-label="__('Edit Rewards')" data-test="edit-rewards" @click="edit('rewards')">{{ __('Edit') }}</button>
                            </template>
                            <SettingRow v-for="{ side, label } in sides" :key="side" :label="label">
                                <template #desc>
                                    <p v-if="rules[`${side}_reward`]?.kind === 'points' && !loyaltyOn" class="form-note form-note--warn" :data-test="`${side}-points-loyalty-off`">
                                        <IconAlertTriangle aria-hidden="true" />{{ pointsWhileLoyaltyOffText(pointsName, pointsWaitDays) }}
                                    </p>
                                </template>
                                <span :data-test="`${side}-reward`">{{ reward(side) }}</span>
                            </SettingRow>
                        </ViewSection>

                        <ViewSection :title="__('Limits')" :scope="__('Caps and checks on every referral.')" data-test="limits">
                            <template v-if="canEdit" #action>
                                <button type="button" class="page-btn page-btn--sec page-btn--sm" :aria-label="__('Edit Limits')" data-test="edit-limits" @click="edit('limits')">{{ __('Edit') }}</button>
                            </template>
                            <SettingRow :label="__('Yearly Cap')" :desc="__('Past it, the referrer gets nothing more that calendar year; their friends are still rewarded.')">
                                <span data-test="yearly-cap">{{ __('Up to :count successful referrals per member, per year', { count: rules.yearly_cap }) }}</span>
                            </SettingRow>
                            <SettingRow :label="__('Fraud Checks')" :desc="__('A voided first order, or one refunded below the minimum, takes both rewards back')">
                                <span data-test="checks">{{ rules.checks.length ? rules.checks.map(referralCheckLabel).join(', ') : __('None') }}</span>
                            </SettingRow>
                        </ViewSection>
                    </template>
                </div>

                <aside class="bld-sum">
                    <ReferralMembersSee :rules="rules" :tiers="tiers" :voucher-names="voucherNames" :points-name="pointsName" :description="__('In the Mobile App')" />
                </aside>
            </div>
        </div>

        <Dialog :open="editing !== null" @update:open="(open: boolean) => !open && (editing = null)">
            <DialogContent :class="editing === 'limits' ? 'sm:max-w-[440px]' : 'sm:max-w-[560px]'">
                <form class="grid gap-4" :data-test="`${editing}-form`" @submit.prevent="save">
                    <DialogHeader>
                        <DialogTitle>{{ editing ? TITLES[editing] : '' }}</DialogTitle>
                        <DialogDescription class="sr-only">{{ __('Changes apply to friends who join after you save.') }}</DialogDescription>
                    </DialogHeader>

                    <template v-if="editing === 'who'">
                        <FormField :label="__('Who Can Refer')" :error="error('min_tier')">
                            <Dropdown v-model="form.min_tier" :options="tierOptions" :aria-label="__('Who Can Refer')" :invalid="!!error('min_tier')" test-id="min-tier" />
                        </FormField>
                        <FormField :label="__('Minimum First Order')" :error="error('min_order')">
                            <PresetNumber
                                v-model="form.min_order"
                                :presets="['0', '10', '20', '30']"
                                :preset-label="(preset: string) => (preset === '0' ? __('No minimum') : `RM ${preset}`)"
                                custom-default="25"
                                :unlimited="false"
                                prefix="RM"
                                unit=""
                                :label="__('Minimum First Order')"
                                min="1"
                                step="0.01"
                                :max="String(limits.minOrder / 100)"
                                :invalid="!!error('min_order')"
                                test-id="min-order"
                            />
                        </FormField>
                        <FormField :label="__('Within Days of Joining')" :error="error('within_days')">
                            <PresetNumber
                                v-model="form.within_days"
                                :presets="['7', '14', '30']"
                                :preset-label="(preset: string) => __(':count days', { count: preset })"
                                custom-default="45"
                                :unit="__('days')"
                                :label="__('Within Days of Joining')"
                                :max="String(limits.withinDays)"
                                :invalid="!!error('within_days')"
                                test-id="within-days"
                            />
                        </FormField>
                    </template>

                    <template v-else-if="editing === 'rewards'">
                        <fieldset v-for="{ side, title } in sides" :key="side" class="m-0 grid min-w-0 gap-2.5 border-0 p-0" :data-test="`${side}-reward-field`">
                            <legend class="fld-l mb-2">{{ title }}</legend>
                            <SegmentedSwitch v-model="form[side].kind" :options="kindOptions" :aria-label="title" class="justify-self-start" :data-test="`${side}-kind`" />
                            <FormField
                                v-if="form[side].kind === 'voucher'"
                                :label="__('Voucher')"
                                :hint="voucherProblem(side) ?? __('Only vouchers open to every member are listed.')"
                                :error="error(`${side}_reward.voucher_id`, `${side}_reward.kind`, `${side}_reward`)"
                            >
                                <Dropdown
                                    v-model="form[side].voucher"
                                    :options="voucherOptions"
                                    searchable
                                    :placeholder="__('Choose a voucher')"
                                    :aria-label="__('Voucher')"
                                    :invalid="!!error(`${side}_reward.voucher_id`)"
                                    :test-id="`${side}-voucher`"
                                />
                            </FormField>
                            <FormField v-else-if="form[side].kind === 'points'" :label="unitTitle" :for="`${side}_points`" :error="error(`${side}_reward.points`)">
                                <AffixInput
                                    :id="`${side}_points`"
                                    v-model="form[side].points"
                                    class="max-w-44"
                                    :suffix="pointsName.many"
                                    min="1"
                                    :max="String(limits.points)"
                                    step="1"
                                    :invalid="!!error(`${side}_reward.points`)"
                                    :data-test="`${side}-points`"
                                />
                            </FormField>
                            <p v-if="form[side].kind === 'points' && !loyaltyOn" class="form-note form-note--warn">
                                <IconAlertTriangle aria-hidden="true" />{{ pointsWhileLoyaltyOffText(pointsName, pointsWaitDays) }}
                            </p>
                        </fieldset>
                    </template>

                    <template v-else-if="editing === 'limits'">
                        <FormField :label="__('Successful Referrals per Member, per Year')" for="yearly_cap" :error="error('yearly_cap')">
                            <input
                                id="yearly_cap"
                                v-model="form.yearly_cap"
                                class="inp max-w-44"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                :max="limits.yearlyCap"
                                step="1"
                                :aria-invalid="!!error('yearly_cap') || undefined"
                                data-test="yearly-cap-input"
                            />
                        </FormField>
                        <FormField :label="__('Fraud Checks')" :hint="__('A voided first order, or one refunded below the minimum, always takes both rewards back.')" :error="error('checks', 'checks.0', 'checks.1')">
                            <ChoiceChips v-model="form.checks" :options="checkOptions" :label="__('Fraud Checks')" :invalid="!!error('checks')" test-id="checks-input" />
                        </FormField>
                    </template>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="page-btn page-btn--sec" @click="editing = null">{{ __('Cancel') }}</button>
                        <button type="submit" class="page-btn" :disabled="form.processing" data-test="save-rules">{{ __('Save') }}</button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </CdpLayout>
</template>
