<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { IconAlertCircle, IconChevronRight, IconInfoCircle, IconPlus, IconStar } from '@tabler/icons-vue';
import { computed, onMounted, ref } from 'vue';
import { tierSwatch } from '@/analytics';
import { addDays } from '@/calendar';
import AffixInput from '@/components/form/AffixInput.vue';
import BuilderBar from '@/components/form/BuilderBar.vue';
import ChoiceChips from '@/components/form/ChoiceChips.vue';
import DateField from '@/components/form/DateField.vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import SwitchCard from '@/components/form/SwitchCard.vue';
import ToggleBox from '@/components/form/ToggleBox.vue';
import MembersSee from '@/components/loyalty/MembersSee.vue';
import TierSheet from '@/components/loyalty/TierSheet.vue';
import type { TierDraft } from '@/components/loyalty/TierSheet.vue';
import Panel from '@/components/page/Panel.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { __, formatDate, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { channelLabel, offeredChannels, pointsAmount, tierExtras, tierMoveDownLabel, tierPeriodLabel, tierReviewLabel, tierSummary } from '@/loyalty';
import type { ProgrammeRules } from '@/loyalty';
import { rememberedLink } from '@/periodScope';
import type { LoyaltyChannel, LoyaltySettings, RewardVoucher, SharedProps, TierMoveDown, TierPeriod, TierReview } from '@/types/cdp';
import { useUnsaved } from '@/unsaved';

/**
 * Edit Points Settings or Edit Tier Settings (CDP hi-fi `loyalty-settings.html?edit=points|tiers`): one part of the
 * programme as form sections, with What Members See following the form beside it. Saving sends the whole programme,
 * the part not shown as it is, and makes its next version, to start on the day chosen (HITL 39): today, or 00:00 of a
 * later day. A change already waiting to start is where the form starts from, and saving takes its place.
 *
 * The tiers are a ladder of rows (HITL 40): each opens its editor in a slide-over (TierSheet), with its rewards, perk
 * and Who Would Move; Apply puts the tier in the form, and Save Changes saves. `?tier=GOLD` opens one tier's editor
 * on load, `?tier=new` a new one.
 */
const props = defineProps<{
    part: 'points' | 'tiers';
    programme: LoyaltySettings;
    /** The day the change waiting to start starts on; null when none waits. */
    waitingOn: string | null;
    /** The day the form suggests. */
    startsOn: string;
    today: string;
    lastDay: string;
    maxTiers: number;
    /** Whether the Tenant has the Mobile App: without it, its channel and claiming vouchers are not offered (HITL 37). */
    mobileApp: boolean;
    /** The Vouchers a tier may give (HITL 40): none without the Mobile App. */
    vouchers: RewardVoucher[];
    maxPerk: number;
    /** A tier's code, or `new`, to open its editor on load. */
    openTier: string | null;
}>();

const nav = computed(() => usePage<SharedProps>().props.nav);
const title = computed(() => (props.part === 'points' ? __('Edit Points Settings') : __('Edit Tier Settings')));

/** The expiry choices: the prototype's, and the saved one when it is another. */
const EXPIRY_MONTHS = [6, 12, 18, 24];

/** How tiers are counted (HITL 35): the prototype's choices, in its order. */
const PERIODS: TierPeriod[] = ['rolling_12', 'calendar_year'];
const REVIEWS: TierReview[] = ['monthly', 'quarterly', 'yearly'];
const MOVES_DOWN: TierMoveDown[] = ['one_tier', 'qualified'];

/**
 * Where Members earn and spend (HITL 37), in the hi-fi's order, of the channels the Tenant has. Points are spent only
 * through the consumer API, so never at the POS.
 */
const earnOptions = computed(() => offeredChannels<LoyaltyChannel>(['pos', 'mini_program', 'app'], props.mobileApp).map((value) => ({ value, label: channelLabel(value) })));
const spendOptions = computed(() => offeredChannels<'mini_program' | 'app'>(['mini_program', 'app'], props.mobileApp).map((value) => ({ value, label: channelLabel(value) })));

// Staff type ringgit and multipliers; the server keeps sen and basis points, so the form converts both ways.
const form = useForm({
    enabled: props.programme.enabled,
    earn_on: props.programme.earn_on,
    points_per_ringgit: String(Number(props.programme.points_per_ringgit)),
    earn_channels: [...props.programme.earn_channels],
    tiers: props.programme.tiers.map(
        (tier): TierDraft => ({
            code: tier.code,
            name: tier.name,
            from_points: String(tier.from_points),
            multiplier: String(tier.multiplier_bp / 10000),
            reward_up: tier.reward_up === null ? '' : String(tier.reward_up),
            reward_birthday: tier.reward_birthday === null ? '' : String(tier.reward_birthday),
            reward_monthly: tier.reward_monthly === null ? '' : String(tier.reward_monthly),
            perk: tier.perk ?? '',
        }),
    ),
    tier_period: props.programme.tier_period,
    tier_review: props.programme.tier_review,
    tier_move_down: props.programme.tier_move_down,
    points_name_one: props.programme.points_name_one,
    points_name_many: props.programme.points_name_many,
    expiry: props.programme.expiry_months === null ? 'never' : String(props.programme.expiry_months),
    redemption_points: String(props.programme.redemption_points),
    redemption_unit_ringgit: (props.programme.redemption_unit / 100).toFixed(2),
    minimum_units: String(props.programme.minimum_units),
    points_to_cash: props.programme.points_to_cash,
    spend_max_share: String(props.programme.spend_max_share),
    spend_channels: [...props.programme.spend_channels],
    points_to_voucher: props.programme.points_to_voucher,
    starts_on: props.startsOn,
});

const seeFrom = computed(() =>
    form.starts_on && form.starts_on > props.today ? __('As Members will see it from :day', { day: formatDate(form.starts_on) }) : __('As Members will see it once saved'),
);

/**
 * The day a removed tier's Members move: the daily tier review (00:20) on the day the change starts, or tomorrow's for
 * a change starting today, as today's has run.
 */
const removedTierMovesOn = computed(() => (form.starts_on && form.starts_on > props.today ? form.starts_on : addDays(props.today, 1)));

const expiryOptions = computed(() => {
    const saved = props.programme.expiry_months;
    const months = saved === null || EXPIRY_MONTHS.includes(saved) ? EXPIRY_MONTHS : [...EXPIRY_MONTHS, saved].sort((a, b) => a - b);

    return [...months.map((each) => ({ value: String(each), label: __(':months months', { months: each }) })), { value: 'never', label: __('Never') }];
});

const { state: saveState, label: saveStateText } = useUnsaved(() => form.isDirty);

/** A number as typed, or 0 while it is not one, for What Members See. */
function typed(value: string | number): number {
    const number = Number(value);

    return Number.isFinite(number) ? number : 0;
}

/** The names of the Vouchers a tier may give, by ID. */
const voucherNames = computed(() => Object.fromEntries(props.vouchers.map((voucher) => [String(voucher.id), voucher.name])));

/** A tier's rewards by name and its perk, as the form holds them. */
function extrasOf(tier: TierDraft) {
    const id = (value: string): number | null => (value === '' ? null : Number(value));

    return tierExtras(
        { reward_up: id(tier.reward_up), reward_birthday: id(tier.reward_birthday), reward_monthly: id(tier.reward_monthly), perk: tier.perk },
        voucherNames.value,
        props.mobileApp,
    );
}

const rules = computed<ProgrammeRules>(() => ({
    enabled: form.enabled,
    earnOn: form.earn_on,
    rate: typed(form.points_per_ringgit),
    earnChannels: offeredChannels(form.earn_channels, props.mobileApp),
    tiers: form.tiers.map((tier) => ({
        name: tier.name.trim(),
        fromPoints: Math.round(typed(tier.from_points)),
        multiplier: typed(tier.multiplier),
        ...extrasOf(tier),
    })),
    tierPeriod: form.tier_period,
    tierReview: form.tier_review,
    tierMoveDown: form.tier_move_down,
    // An empty name reads as the default until staff type one, so the copy beside the form stays a sentence.
    pointsName: { one: form.points_name_one.trim() || __('point'), many: form.points_name_many.trim() || __('points') },
    expiryMonths: form.expiry === 'never' ? null : Number(form.expiry),
    pointsToCash: form.points_to_cash,
    redemptionPoints: typed(form.redemption_points),
    redemptionUnitSen: Math.round(typed(form.redemption_unit_ringgit) * 100),
    minimumUnits: typed(form.minimum_units),
    spendMaxShare: typed(form.spend_max_share),
    spendChannels: offeredChannels(form.spend_channels, props.mobileApp),
    pointsToVoucher: props.mobileApp && form.points_to_voucher,
}));

/**
 * A whole number scaled from what staff typed, or what they typed when it is not a number, for the server to reject.
 * A `type="number"` field's v-model holds a number once typed in, so the value may be either.
 */
function scaled(value: string | number, by: number): number | string {
    const number = Number(value);

    return String(value).trim() === '' || Number.isNaN(number) ? value : Math.round(number * by);
}

/**
 * A new tier's code, made from its name: a tier keeps its code for good, as Members' tiers refer to it, so a renamed
 * tier keeps its own and only a new one takes a code.
 */
function codeFor(name: string, taken: Set<string>): string {
    const base = (name.toUpperCase().replace(/[^A-Z0-9]+/g, '_').replace(/^[^A-Z]+|_+$/g, '') || 'TIER').slice(0, 26);
    let code = base;

    for (let n = 2; taken.has(code); n++) {
        code = `${base}_${n}`;
    }

    taken.add(code);

    return code;
}

function save(): void {
    form.transform((data) => {
        const taken = new Set(data.tiers.map((tier) => tier.code).filter(Boolean));

        return {
            enabled: data.enabled,
            earn_on: data.earn_on,
            points_per_ringgit: data.points_per_ringgit,
            earn_channels: data.earn_channels,
            tiers: data.tiers.map((tier) => ({
                code: tier.code || codeFor(tier.name, taken),
                name: tier.name,
                from_points: scaled(tier.from_points, 1),
                multiplier_bp: scaled(tier.multiplier, 10000),
                reward_up: tier.reward_up === '' ? null : Number(tier.reward_up),
                reward_birthday: tier.reward_birthday === '' ? null : Number(tier.reward_birthday),
                reward_monthly: tier.reward_monthly === '' ? null : Number(tier.reward_monthly),
                perk: tier.perk.trim() === '' ? null : tier.perk.trim(),
            })),
            tier_period: data.tier_period,
            tier_review: data.tier_review,
            tier_move_down: data.tier_move_down,
            points_name_one: data.points_name_one,
            points_name_many: data.points_name_many,
            expiry_months: data.expiry === 'never' ? null : Number(data.expiry),
            redemption_points: data.redemption_points,
            redemption_unit: scaled(data.redemption_unit_ringgit, 100),
            minimum_units: data.minimum_units,
            points_to_cash: data.points_to_cash,
            spend_max_share: data.spend_max_share,
            spend_channels: data.spend_channels,
            points_to_voucher: data.points_to_voucher,
            starts_on: data.starts_on,
        };
    }).put('/loyalty', { preserveScroll: true });
}

// The tier being edited in the slide-over: its place in the ladder, the ladder's length for a new one.
const editing = ref<number | null>(null);
const sheetOpen = ref(false);

function editTier(index: number): void {
    editing.value = index;
    sheetOpen.value = true;
}

function applyTier(tier: TierDraft): void {
    if (editing.value === null) {
        return;
    }

    form.tiers.splice(editing.value, editing.value < form.tiers.length ? 1 : 0, tier);
}

function removeTier(): void {
    if (editing.value !== null && editing.value > 0) {
        form.tiers.splice(editing.value, 1);
    }
}

onMounted(() => {
    if (props.part !== 'tiers' || props.openTier === null) {
        return;
    }

    const at = props.openTier === 'new' ? (form.tiers.length < props.maxTiers ? form.tiers.length : -1) : form.tiers.findIndex((tier) => tier.code === props.openTier);

    if (at >= 0) {
        editTier(at);
    }
});

/** The server's errors name the stored fields: tiers.1.from_points, redemption_unit. */
function error(key: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[key];
}

/** A tier's save errors, by the slide-over's fields: its code is made from its name. */
function tierErrors(index: number): Partial<Record<'name' | 'from_points' | 'multiplier' | 'reward_up' | 'reward_birthday' | 'reward_monthly' | 'perk', string>> {
    return {
        name: error(`tiers.${index}.name`) ?? error(`tiers.${index}.code`),
        from_points: error(`tiers.${index}.from_points`),
        multiplier: error(`tiers.${index}.multiplier_bp`),
        reward_up: error(`tiers.${index}.reward_up`),
        reward_birthday: error(`tiers.${index}.reward_birthday`),
        reward_monthly: error(`tiers.${index}.reward_monthly`),
        perk: error(`tiers.${index}.perk`),
    };
}

/** A tier row's first save error, to open the tier for. */
function tierError(index: number): string | undefined {
    return Object.values(tierErrors(index)).find(Boolean);
}
</script>

<template>
    <CdpLayout :title="title" back-href="/loyalty">
        <BuilderBar>
            <template #left>
                <span class="id-tile id-tile--more" aria-hidden="true"><IconStar /></span>
                <b class="bbar-name" data-test="bar-name">{{ __('Loyalty Programme') }}</b>
                <span class="bbar-meta">
                    <span class="status-chip" :class="programme.enabled ? 'status-chip--good' : 'status-chip--muted'" data-test="bar-stage">{{ programme.enabled ? __('On') : __('Off') }}</span>
                    <span class="bbar-m">{{ part === 'points' ? __('Points Settings') : __('Tier Settings') }}</span>
                </span>
            </template>
            <span class="save-state" :data-state="saveState" data-test="save-state">{{ saveStateText }}</span>
            <Link href="/loyalty" class="page-btn page-btn--sec page-btn--sm" data-test="cancel">{{ __('Cancel') }}</Link>
            <button type="submit" form="loyalty-form" class="page-btn page-btn--sm" :disabled="form.processing || !form.isDirty" data-test="save-loyalty">{{ __('Save Changes') }}</button>
        </BuilderBar>

        <div class="@container">
            <div class="bld">
                <div class="bld-work">
                    <Panel panel-class="list-card form-card">
                        <form id="loyalty-form" :data-test="`loyalty-${part}`" @submit.prevent="save">
                            <p v-if="form.errors.enabled" class="fld-err m-4!" role="alert" data-test="loyalty-error"><IconAlertCircle aria-hidden="true" />{{ form.errors.enabled }}</p>

                            <template v-if="part === 'points'">
                                <FormSection :title="__('Loyalty Programme')" :description="__('Whether the programme runs at all. Each way to earn and spend below can be turned off on its own.')">
                                    <SwitchCard
                                        v-model="form.enabled"
                                        :title="__('Loyalty Is On')"
                                        :description="__('Off: no points are earned or spent, and tiers are not reviewed. Balances and tiers are kept.')"
                                        test-id="loyalty-enabled"
                                    />
                                </FormSection>

                                <FormSection :title="__('Points Name and Expiry')" :description="__('What Members call points in the app, the mini program and at the till, and how long they have to spend them.')">
                                    <div class="fld-pair">
                                        <FormField :label="__('Name for One Point')" for="points_name_one" :hint="__('As in 1 point.')" :error="form.errors.points_name_one">
                                            <input
                                                id="points_name_one"
                                                v-model="form.points_name_one"
                                                class="inp"
                                                type="text"
                                                maxlength="20"
                                                required
                                                :aria-invalid="!!form.errors.points_name_one || undefined"
                                                data-test="points-name-one"
                                            />
                                        </FormField>
                                        <FormField :label="__('Name for Many Points')" for="points_name_many" :hint="__('As in 250 points.')" :error="form.errors.points_name_many">
                                            <input
                                                id="points_name_many"
                                                v-model="form.points_name_many"
                                                class="inp"
                                                type="text"
                                                maxlength="20"
                                                required
                                                :aria-invalid="!!form.errors.points_name_many || undefined"
                                                data-test="points-name-many"
                                            />
                                        </FormField>
                                    </div>
                                    <FormField :label="__('Points Expire After')" :hint="__('Counted from the business day of the order that earned them.')" :error="error('expiry_months')">
                                        <SegmentedSwitch v-model="form.expiry" :options="expiryOptions" :aria-label="__('Points Expire After')" data-test="expiry" />
                                    </FormField>
                                </FormSection>

                                <FormSection :title="__('Ways to Earn')" :description="__('Each tier multiplies the spend rate. The multiple is set on the tier.')">
                                    <ToggleBox
                                        v-model="form.earn_on"
                                        :title="__('Earn Points on Spend')"
                                        :description="__('Off: no order earns points. Members keep and spend the points they hold, and their orders still count toward tiers.')"
                                        test-id="earn-on"
                                    >
                                        <FormField :label="__('Points for Each RM1 Spent')" for="points_per_ringgit" :hint="__('On what the order collected, rounded down.')" :error="form.errors.points_per_ringgit">
                                            <input
                                                id="points_per_ringgit"
                                                v-model="form.points_per_ringgit"
                                                class="inp max-w-40"
                                                type="number"
                                                inputmode="decimal"
                                                min="0.01"
                                                max="100"
                                                step="0.01"
                                                required
                                                :aria-invalid="!!form.errors.points_per_ringgit || undefined"
                                                data-test="points-per-ringgit"
                                            />
                                        </FormField>
                                        <FormField :label="__('Where Members Earn')" :hint="__('An order anywhere else earns no points, but still counts toward tiers.')" :error="error('earn_channels')">
                                            <ChoiceChips v-model="form.earn_channels" :options="earnOptions" :label="__('Where Members Earn')" :invalid="!!error('earn_channels')" test-id="earn-channels" />
                                        </FormField>
                                    </ToggleBox>
                                </FormSection>

                                <FormSection :title="__('Ways to Spend')">
                                    <ToggleBox
                                        v-model="form.points_to_cash"
                                        :title="__('Spend Points for Amount Off')"
                                        :description="__('At checkout, taken off the order before tax.')"
                                        test-id="points-to-cash"
                                    >
                                        <div class="fld-pair">
                                            <FormField :label="__('Points for Each Unit Off')" for="redemption_points" :error="form.errors.redemption_points">
                                                <input
                                                    id="redemption_points"
                                                    v-model="form.redemption_points"
                                                    class="inp"
                                                    type="number"
                                                    inputmode="numeric"
                                                    min="1"
                                                    step="1"
                                                    required
                                                    :aria-invalid="!!form.errors.redemption_points || undefined"
                                                    data-test="redemption-points"
                                                />
                                            </FormField>
                                            <FormField :label="__('What a Unit Is Worth')" for="redemption_unit" :error="error('redemption_unit')">
                                                <AffixInput id="redemption_unit" v-model="form.redemption_unit_ringgit" prefix="RM" min="0.01" step="0.01" required :invalid="!!error('redemption_unit')" data-test="redemption-unit" />
                                            </FormField>
                                        </div>
                                        <div class="fld-pair">
                                            <FormField :label="__('Fewest Units at a Time')" for="minimum_units" :error="form.errors.minimum_units">
                                                <input
                                                    id="minimum_units"
                                                    v-model="form.minimum_units"
                                                    class="inp"
                                                    type="number"
                                                    inputmode="numeric"
                                                    min="1"
                                                    step="1"
                                                    required
                                                    :aria-invalid="!!form.errors.minimum_units || undefined"
                                                    data-test="minimum-units"
                                                />
                                            </FormField>
                                            <FormField
                                                :label="__('Most of an Order Points Can Pay')"
                                                for="spend_max_share"
                                                :hint="__('Of what the order is due, before tax.')"
                                                :error="error('spend_max_share')"
                                            >
                                                <AffixInput
                                                    id="spend_max_share"
                                                    v-model="form.spend_max_share"
                                                    suffix="%"
                                                    min="1"
                                                    max="100"
                                                    step="1"
                                                    required
                                                    :invalid="!!error('spend_max_share')"
                                                    data-test="spend-max-share"
                                                />
                                            </FormField>
                                        </div>
                                        <FormField
                                            :label="__('Where Members Spend Points')"
                                            :hint="__('Not at the POS: the till does not take points.')"
                                            :error="error('spend_channels')"
                                        >
                                            <ChoiceChips
                                                v-model="form.spend_channels"
                                                :options="spendOptions"
                                                :label="__('Where Members Spend Points')"
                                                :invalid="!!error('spend_channels')"
                                                test-id="spend-channels"
                                            />
                                        </FormField>
                                    </ToggleBox>
                                    <SwitchCard
                                        v-if="mobileApp"
                                        v-model="form.points_to_voucher"
                                        class="mt-2"
                                        :title="__('Claim Vouchers with Points')"
                                        :description="__('Each voucher sets its own points price.')"
                                        test-id="points-to-voucher"
                                    />
                                    <p v-if="nav.vouchers" class="form-note mb-0!">
                                        <IconInfoCircle aria-hidden="true" />
                                        <span>
                                            {{ __('Which vouchers members can claim, and their points price, are set in') }}
                                            <Link :href="rememberedLink('/rewards')">{{ __('Points-to-voucher') }}</Link>.
                                        </span>
                                    </p>
                                </FormSection>
                            </template>

                            <template v-else>
                                <FormSection wide :title="__('Tier Ladder')" :description="__('A Member reaches a tier on their qualifying points: the base points their orders earn over the period counted, after refunds and voids. A tier\'s multiplier does not speed up reaching the next. Each tier earns at least as much as the one below it.')">
                                    <div>
                                        <table class="tier-ladder" data-test="tiers">
                                            <thead>
                                                <tr>
                                                    <th>{{ __('Tier') }}</th>
                                                    <th class="tier-ladder-from">{{ __('Qualifying Points a Year') }}</th>
                                                    <th class="tier-ladder-earns">{{ __('Earns') }}</th>
                                                    <th>{{ __('Rewards and Perks') }}</th>
                                                    <th class="tier-ladder-x"><span class="sr-only">{{ __('Edit') }}</span></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr v-for="(tier, index) in form.tiers" :key="index" class="tier-ladder-row" :data-test="`tier-${index}`" @click="editTier(index)">
                                                    <td>
                                                        <div class="tier-ladder-name">
                                                            <i class="swatch" :style="{ background: tierSwatch(index) }" aria-hidden="true" />
                                                            <b>{{ tier.name }}</b>
                                                        </div>
                                                        <p v-if="tierError(index)" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ tierError(index) }}</p>
                                                    </td>
                                                    <td class="tier-ladder-from">
                                                        <span v-if="index === 0" class="tier-ladder-first">{{ __('From the first order') }}</span>
                                                        <template v-else>{{ formatNumber(Number(tier.from_points)) }}</template>
                                                    </td>
                                                    <td class="tier-ladder-earns">{{ __(':times×', { times: pointsAmount(Number(tier.multiplier)) }) }}</td>
                                                    <td class="tier-ladder-sum" :data-test="`tier-${index}-sum`">{{ tierSummary(extrasOf(tier)) }}</td>
                                                    <td class="tier-ladder-x">
                                                        <a
                                                            :href="`/loyalty/edit/tiers?tier=${tier.code || 'new'}`"
                                                            class="tier-ladder-edit"
                                                            :aria-label="__('Edit :tier', { tier: tier.name })"
                                                            :data-test="`edit-tier-${index}`"
                                                            @click.prevent.stop="editTier(index)"
                                                        >
                                                            <span>{{ __('Edit') }}</span><IconChevronRight :size="14" aria-hidden="true" />
                                                        </a>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <p v-if="form.errors.tiers" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ form.errors.tiers }}</p>
                                    <div v-if="form.tiers.length < maxTiers">
                                        <button type="button" class="page-btn page-btn--sec page-btn--sm" data-test="add-tier" @click="editTier(form.tiers.length)">
                                            <IconPlus :size="14" />{{ __('Add a Tier') }}
                                        </button>
                                    </div>
                                    <p class="fld-hint" data-test="removed-tier-hint">
                                        {{
                                            __('A Member whose tier you remove takes the tier their qualifying points give on :day. :count tiers at most.', {
                                                day: formatDate(removedTierMovesOn),
                                                count: formatNumber(maxTiers),
                                            })
                                        }}
                                    </p>
                                </FormSection>

                                <FormSection
                                    :title="__('How Tiers Are Counted')"
                                    :description="__('A Member moves up on the order that takes them over a threshold, keeps the tier 12 months, and is then reviewed on the next review day, on the 1st.')"
                                >
                                    <FormField :label="__('Period Counted')" :error="error('tier_period')">
                                        <Dropdown
                                            id="tier_period"
                                            v-model="form.tier_period"
                                            :options="PERIODS.map((value) => ({ value, label: tierPeriodLabel(value) }))"
                                            :aria-label="__('Period Counted')"
                                            :invalid="!!error('tier_period')"
                                            test-id="tier-period"
                                        />
                                    </FormField>
                                    <FormField :label="__('How Often Tiers Are Reviewed')" :error="error('tier_review')">
                                        <Dropdown
                                            id="tier_review"
                                            v-model="form.tier_review"
                                            :options="REVIEWS.map((value) => ({ value, label: tierReviewLabel(value) }))"
                                            :aria-label="__('How Often Tiers Are Reviewed')"
                                            :invalid="!!error('tier_review')"
                                            test-id="tier-review"
                                        />
                                    </FormField>
                                    <FormField
                                        :label="__('How Members Move Down')"
                                        :hint="__('One tier at each review, or straight to the tier their qualifying points reach.')"
                                        :error="error('tier_move_down')"
                                    >
                                        <Dropdown
                                            id="tier_move_down"
                                            v-model="form.tier_move_down"
                                            :options="MOVES_DOWN.map((value) => ({ value, label: tierMoveDownLabel(value) }))"
                                            :aria-label="__('How Members Move Down')"
                                            :invalid="!!error('tier_move_down')"
                                            test-id="tier-move-down"
                                        />
                                    </FormField>
                                </FormSection>
                            </template>

                            <FormSection :title="__('When Changes Start')" :description="__('Points already earned keep the rules they were earned under.')">
                                <FormField
                                    :label="__('Changes Start')"
                                    for="starts_on"
                                    :hint="__('At the start of the day. Today starts them as soon as you save; an order earns under the rules in force when it was completed.')"
                                    :error="form.errors.starts_on"
                                >
                                    <DateField id="starts_on" :label="__('Changes Start')" v-model="form.starts_on" :min="today" :max="lastDay" required :aria-invalid="!!form.errors.starts_on || undefined" data-test="starts-on" />
                                </FormField>
                                <p v-if="waitingOn" class="form-note mb-0!" data-test="waiting-note">
                                    <IconInfoCircle aria-hidden="true" />
                                    <span>{{ __('These are the rules saved to start on :day. Saving takes their place.', { day: formatDate(waitingOn) }) }}</span>
                                </p>
                            </FormSection>
                        </form>
                    </Panel>
                </div>

                <aside class="bld-sum">
                    <MembersSee :rules="rules" :description="seeFrom" />
                </aside>
            </div>
        </div>

        <TierSheet
            v-if="part === 'tiers' && editing !== null"
            v-model:open="sheetOpen"
            :index="editing"
            :tiers="form.tiers"
            :vouchers="vouchers"
            :mobile-app="mobileApp"
            :max-perk="maxPerk"
            :tier-period="form.tier_period"
            :points-per-ringgit="form.points_per_ringgit"
            :server-errors="tierErrors(editing)"
            :removed-moves-on="formatDate(removedTierMovesOn)"
            @apply="applyTier"
            @remove="removeTier"
        />
    </CdpLayout>
</template>
