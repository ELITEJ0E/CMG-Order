<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import {
    IconAlertCircle,
    IconAlertTriangle,
    IconCashBanknote,
    IconCheck,
    IconCircleCheck,
    IconCoins,
    IconDeviceMobile,
    IconGift,
    IconInfoCircle,
    IconPackage,
    IconPercentage,
    IconPlus,
    IconSend,
    IconSparkles,
    IconStack2,
    IconStar,
    IconTag,
    IconTicket,
    IconWallet,
} from '@tabler/icons-vue';
import { computed, nextTick, ref, watch } from 'vue';
import type { Component } from 'vue';
import AffixInput from '@/components/form/AffixInput.vue';
import BuilderBar from '@/components/form/BuilderBar.vue';
import ChoiceChips from '@/components/form/ChoiceChips.vue';
import DateField from '@/components/form/DateField.vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import OutletPicker from '@/components/form/OutletPicker.vue';
import PresetNumber from '@/components/form/PresetNumber.vue';
import StepBar from '@/components/form/StepBar.vue';
import SwitchCard from '@/components/form/SwitchCard.vue';
import TagCombobox from '@/components/form/TagCombobox.vue';
import TimeField from '@/components/form/TimeField.vue';
import type { DropdownOption, StepState } from '@/components/form/types';
import Panel from '@/components/page/Panel.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import BuilderSummary from '@/components/vouchers/BuilderSummary.vue';
import type { StepDot } from '@/components/vouchers/BuilderSummary.vue';
import EstimatedCost from '@/components/vouchers/EstimatedCost.vue';
import WalletPreview from '@/components/vouchers/WalletPreview.vue';
import { handoffOpener } from '@/handoff';
import { __, formatMoney, formatNumber, formatWeekday } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { orderTypeLabel } from '@/members';
import { rememberedLink } from '@/periodScope';
import type {
    DiscountType,
    VoucherAudience,
    VoucherChoices,
    VoucherDetails,
    VoucherDistribution,
    VoucherDraftState,
    VoucherKind,
    VoucherOrderType,
    VoucherPromo,
    VoucherPromoKind,
    VoucherPromoWho,
    VoucherRewardLink,
    SharedProps,
    VoucherTerms,
    VoucherTimeWindow,
    VoucherUsesPeriod,
    VoucherValidityMode,
    VoucherWhoCanUse,
    VoucherWhoCanUseNames,
} from '@/types/cdp';
import { useUnsaved } from '@/unsaved';
import { buildMissing, buildOffer, DISTRIBUTION_STEP, ELIGIBILITY_STEP, LIMITS_STEP, minSpendStep, REVIEW_STEP, reviewRows as reviewRowsOf, SET_STEPS } from '@/voucherReview';
import type { VoucherBuild } from '@/voucherReview';
import {
    cleanCode,
    codeInitials,
    dealShare,
    datesText,
    distributionName,
    isLineKind,
    limitsWarning,
    MAX_CODES,
    everyOrderType,
    ORDER_TYPES,
    orderTypesOf,
    promoSub,
    promoText,
    sampleCodes,
    suggestCode,
    usesPeriodLabel,
    usesText,
    validityText,
    voucherStageLabel,
    voucherStageTone,
    voucherTypeLabel,
    walletTerms,
    whenText as whenTextOf,
    whoCanUseShort,
    whoCanUseText,
} from '@/vouchers';
import type { VoucherStage } from '@/vouchers';

/**
 * A new Voucher, or Edit Terms (CDP prototype v1.1 `voucher-builder.html`, `voucher-terms.html`) on the form kit, the
 * Wallet Preview (v1.1's `walletCard`) beside it. Before its first issue every term changes, in v1.1's six steps (VC-19):
 * Offer, Eligibility, Schedule, Limits, Distribution, Review, with Back and Continue. Eligibility's Who Can Use It is
 * v1.1's: all Members, some tiers or some Segments, which the CDP checks when an app order holds a copy and when copies
 * are issued. Its Usable at is the Mobile App alone (PD-2). Distribution saves it to the catalogue for Campaigns,
 * Automations and Rewards to give out, puts it on sale for points as a Reward, or sends it Direct to Wallet, in every
 * eligible Member's Wallet while it is active (ADR-049), valid until paused or on fixed dates, or by Promo Code, a
 * shared code or unique ones Members enter in the app (ADR-050). Create Voucher makes it live; Save as Draft, in the step bar, keeps it unfinished, and the
 * builder opens on a draft again at its step (ADR-041 §3). Limits are v1.1's (VC-20), which
 * the CDP enforces when an app order holds a copy (HITL 31), with the CDP's own copy caps. Under the Wallet Preview,
 * v1.1's Summary rail, a row per step that opens it, and Estimated Cost once the offer is set (F8, HITL 106). Once issued,
 * or a direct one is in Wallets (`termsFixed`), the terms are fixed (D9), so only the name and caps change, on one card titled with its name, and the
 * fixed terms read back beside them as Locked Rules; the pinned bar names it (its tile, name, stage and copies issued:
 * v1.1's Wave 2 rule, VC-16) and holds the save state, Cancel and Apply Changes. A live Voucher's Availability pauses it with the other changes. Staff type ringgit; the
 * server keeps sen, so the form converts both ways.
 */
const props = defineProps<{
    voucher: VoucherDetails | null;
    /** A paused Voucher's stage once resumed (Ready, Scheduled or Running), for the Wallet Preview while the switch is off. */
    resumesAs?: VoucherStage | null;
    /** Who Can Use It's choices with their Members now; null once issued, as the terms are fixed. */
    audience?: VoucherAudience | null;
    /** Eligible Items' and Outlets' choices, from the Tenant's orders; null once issued, as the terms are fixed. */
    choices?: VoucherChoices | null;
    /** A draft's choices with no column of their own: how Members get it, and Redeem with Points' fields. */
    draft?: VoucherDraftState | null;
    /** The step to open on: the address's (`?step=`, the Draft page's Step N) or the draft's saved one. */
    step?: number | null;
    /** A created Voucher's Rewards, which Distribution shows read only. */
    rewards?: VoucherRewardLink[];
    /** Whether the Loyalty Rules offer Points-to-voucher now: Redeem with Points says when they do not. */
    pointsToVoucher?: boolean;
}>();

/** Its terms are fixed (D9): once issued, or a Direct to Wallet one once in Wallets (Voucher::termsFixed). */
const locked = computed(() => props.voucher?.termsFixed === true);
/** A draft, an unfinished save (ADR-041 §3), opened again in the new Voucher's builder. */
const drafted = props.voucher?.status === 'draft';
/** Create Voucher's builder: a new Voucher, or a draft. Anything else is Edit Terms of a created one. */
const creating = props.voucher === null || drafted;
/** A live Voucher pauses and resumes in Edit Terms' Availability as well as from its page's header (HITL 32); a draft goes live by Create Voucher. */
const pausable = props.voucher !== null && !props.voucher.ended && !props.voucher.expired && (props.voucher.status === 'active' || props.voucher.status === 'paused');
const back = computed(() => rememberedLink(props.voucher ? `/vouchers/${props.voucher.id}${locked.value ? '?tab=terms' : ''}` : '/vouchers'));
const title = computed(() => (creating ? __('New Voucher') : __('Edit Terms')));
/** A Campaign or an Automation builder opened this one in a new tab (W8): a Voucher created goes back to it. */
const opener = handoffOpener();

const ringgit = (sen: number | null | undefined): string => (sen == null ? '' : (sen / 100).toFixed(2));
const terms = props.voucher?.terms;
/** Promo Code as a draft kept it, or as a created (or copied) Voucher has it. */
const promoStart: VoucherPromo | null = props.draft?.promo ?? props.voucher?.promo ?? null;
/** The Tenant's initials (v1.1's "HH"): the prefix to begin with, and Suggest's fallback. */
const tenantName = usePage<SharedProps>().props.auth.tenantName;
const initials = codeInitials(tenantName);
/** One time from 12am to midnight: all day, as a stored Voucher with days and no times shows it. */
const ALL_DAY: VoucherTimeWindow = { starts_at: '00:00', ends_at: '24:00' };
const EVERY_DAY = [1, 2, 3, 4, 5, 6, 7];
/** Buy X Get Y's items got: Free, or At a Discount (v1.1's tabs). */
type GetKind = 'free' | 'percent';

const form = useForm({
    name: props.voucher?.name ?? '',
    kind: (terms?.kind ?? 'discount') as VoucherKind,
    discount_type: (terms?.discount_type ?? 'amount') as DiscountType,
    amount_ringgit: ringgit(terms?.amount),
    percent: terms?.percent == null ? '' : String(terms.percent),
    max_discount_ringgit: ringgit(terms?.max_discount),
    // None, as v1.1's placeholder, when it is 0.
    min_spend_ringgit: terms?.min_spend ? ringgit(terms.min_spend) : '',
    menu_item_ids: [...(terms?.menu_item_ids ?? [])] as string[],
    // Bonus points' multiplier as staff type it, 2 for ×2 (HITL 27); the server keeps percent.
    points_multiplier: terms?.points_multiplier == null ? '2' : String(terms.points_multiplier / 100),
    // A line-level deal (v1.1's Offer step, its defaults `buyQty 2`, `getQty 1`, `getKind 'free'`, `getPct 50`): its
    // items (one, or a Bundle's), Buy X Get Y's item got, quantities and percent off, and a Member price's or a Bundle's
    // price. A Buy X Get Y saved with its quantities emptied reopens empty.
    deal_items: [...(terms?.deal_item_ids ?? [])] as string[],
    get_item: terms?.get_item_id ?? '',
    buy_qty: terms?.kind === 'buy_x_get_y' ? (terms.buy_qty == null ? '' : String(terms.buy_qty)) : '2',
    get_qty: terms?.kind === 'buy_x_get_y' ? (terms.get_qty == null ? '' : String(terms.get_qty)) : '1',
    // A draft saved At a Discount with no percent yet keeps the tab (`draft.get_kind`).
    get_kind: (props.draft?.get_kind ?? (terms?.get_percent == null ? 'free' : 'percent')) as GetKind,
    get_percent: terms?.get_percent == null ? (props.draft?.get_kind === 'percent' ? '' : '50') : String(terms.get_percent),
    deal_price_ringgit: ringgit(terms?.deal_price),
    validity: (props.voucher?.validity.mode ?? 'fixed') as VoucherValidityMode,
    validity_days: props.voucher?.validity.days == null ? '' : String(props.voucher.validity.days),
    valid_from: terms?.valid_from ?? '',
    valid_until: terms?.valid_until ?? '',
    outlet_ids: [...(terms?.outlet_ids ?? [])] as string[],
    // v1.1: a new Voucher starts with none; a stored one with none (any) opens with every type, as a draft with none
    // ticked yet opens with none.
    order_types: (terms && !props.draft?.no_order_types ? [...(terms.order_types ?? ORDER_TYPES)] : []) as VoucherOrderType[],
    // A draft's unfinished When as it was left; a stored Voucher's times with no days are every day's.
    days: [...(props.draft?.when?.days ?? terms?.days ?? (terms?.times?.length ? EVERY_DAY : []))] as number[],
    times: (props.draft?.when?.times ?? terms?.times ?? (terms?.days?.length ? [ALL_DAY] : [])).map((window) => ({ ...window })) as VoucherTimeWindow[],
    not_on_public_holidays: terms?.not_on_public_holidays ?? false,
    cap_total: props.voucher?.caps.total == null ? '' : String(props.voucher.caps.total),
    cap_per_member: props.voucher?.caps.perMember == null ? '' : String(props.voucher.caps.perMember),
    daily_cap_per_outlet: props.voucher?.caps.perOutletDaily == null ? '' : String(props.voucher.caps.perOutletDaily),
    // HITL 31: a new Voucher's uses are Unlimited, as each copy is used once already (HITL 87).
    uses_per_member: terms?.uses_per_member == null ? '' : String(terms.uses_per_member),
    uses_period: (terms?.uses_period ?? 'total') as VoucherUsesPeriod,
    stackable: terms?.stackable ?? false,
    who_can_use: (terms?.who_can_use ?? 'all') as VoucherWhoCanUse,
    tier_codes: terms?.tier_codes ?? ([] as string[]),
    segment_ids: terms?.segment_ids ?? ([] as number[]),
    paused: props.voucher?.status === 'paused',
    // Distribution (step 5), as a draft saved it; a new Voucher has none until chosen.
    distribution: (props.draft?.distribution ?? null) as VoucherDistribution | null,
    points: props.draft?.points == null ? '' : String(props.draft.points),
    // v1.1 starts at 1 per member; a draft saved with Redeem with Points and none kept is Unlimited ('').
    redemptions_per_member: props.draft?.distribution === 'points' ? (props.draft.redemptions_per_member == null ? '' : String(props.draft.redemptions_per_member)) : '1',
    redeem_until: props.draft?.redeem_until ?? '',
    // Promo Code (v1.1 `codeForm`): Shared to begin with; 500 unique codes with the Tenant's initials as their prefix.
    promo_kind: (promoStart?.kind ?? 'shared') as VoucherPromoKind,
    promo_code: promoStart?.code ?? '',
    promo_count: promoStart?.count == null ? (promoStart ? '' : '500') : String(promoStart.count),
    promo_prefix: promoStart ? (promoStart.prefix ?? '') : initials,
    promo_suffix: promoStart?.suffix ?? '',
    promo_who: (promoStart?.who ?? 'any') as VoucherPromoWho,
});

const cash = computed(() => form.kind === 'cash');
const bonus = computed(() => form.kind === 'bonus_points');
const discount = computed(() => form.kind === 'discount');
/** A line-level deal: it names its own items, so no Eligible Items, and no Minimum Spend in Limits (v1.1 `ITEM_TYPES`). */
const lines = computed(() => isLineKind(form.kind));
/** A Free item's Minimum Subtotal, on the Offer step: it binds the form's minimum spend. */
const freeItem = computed(() => form.kind === 'free_item');
/**
 * Minimum Spend, in Limits: money off's (v1.1 `MONEY_OFF`), and a stored Bonus Points Voucher's that has one, which
 * must stay editable. Hidden, it saves none.
 */
const keptMinSpend = terms?.kind === 'bonus_points' && terms.min_spend > 0;
const minSpendShown = computed(() => discount.value || (bonus.value && keptMinSpend));
/** Percentage at 40% or more with no maximum (v1.1's warning). */
const uncapped = computed(() => form.kind === 'discount' && form.discount_type === 'percent' && Number(form.percent) >= 40 && String(form.max_discount_ringgit).trim() === '');

/**
 * A whole number of sen from what staff typed, or what they typed when it is not a number, for the server to reject.
 * A `type="number"` field's v-model holds a number once typed in.
 */
function sen(value: string | number): number | string | null {
    const number = Number(value);

    if (String(value).trim() === '') {
        return null;
    }

    return Number.isNaN(number) ? value : Math.round(number * 100);
}

/** A whole number, or null when the field is empty. */
function whole(value: string | number): number | string | null {
    return String(value).trim() === '' ? null : Number.isNaN(Number(value)) ? value : Number(value);
}

/** Uses per member as a number, '' (Unlimited) as null. */
const uses = computed(() => whole(form.uses_per_member));

// ---- The choices.

/**
 * Voucher Type's tiles (v1.1 `voucher-builder.html` `TYPES`, `TYPE_IC`), in v1.1's order and words, each one to choose.
 * Percentage and Amount Off are each a discount, by its type; Cash Voucher, ours, sits after Amount Off. Buy 1 Free 1,
 * Buy X Get Y, Free Item, Bundle and Member Price each change the bill line by line: the CDP works them out on the
 * lines the app's checkout sends (the consumer contract §6, ADR-041 §1).
 */
type Tile = 'percent' | 'amount' | Exclude<VoucherKind, 'discount'>;
const types = computed<{ key: Tile; title: string; text: string; icon: Component }[]>(() => [
    { key: 'buy_1_free_1', title: __('Buy 1 Free 1'), text: __('Buy an item, get one free: the same item or another.'), icon: IconGift },
    { key: 'buy_x_get_y', title: __('Buy X Get Y'), text: __('Buy a set quantity, get items free or at a discount.'), icon: IconStack2 },
    { key: 'percent', title: __('Percentage'), text: __('A percentage off eligible items or the order, e.g. 50% off.'), icon: IconPercentage },
    { key: 'amount', title: __('Amount Off'), text: __('Money off eligible items or the order.'), icon: IconCashBanknote },
    { key: 'cash', title: __('Cash Voucher'), text: __('A fixed amount that pays the bill after tax, like cash. Any value left over is forfeited.'), icon: IconWallet },
    { key: 'free_item', title: __('Free Item'), text: __('A free item, optionally once the order subtotal reaches a set amount.'), icon: IconSparkles },
    { key: 'bonus_points', title: __('Bonus Points'), text: __('Extra points instead of a discount, e.g. double points on weekday afternoons.'), icon: IconStar },
    { key: 'bundle', title: __('Bundle'), text: __('Two or more items together at a set member price, e.g. a combo and a drink for RM 15.90.'), icon: IconPackage },
    { key: 'member_price', title: __('Member Price'), text: __('An item at a set member price, e.g. a combo for RM 9.90.'), icon: IconTag },
]);

/** The tile picked: a discount's by its type, else the kind's own. Picking one sets both. */
const tile = computed<Tile>({
    get: () => (form.kind === 'discount' ? form.discount_type : form.kind),
    set: (picked) => {
        form.kind = picked === 'percent' || picked === 'amount' ? 'discount' : picked;

        if (picked === 'percent' || picked === 'amount') {
            form.discount_type = picked;
        }
    },
});

/** Bonus points' multipliers to pick from; Custom takes ×1.5 to ×10 in halves. */
const MULTIPLIERS = ['2', '3', '4', '5'];

/** Buy X Get Y's items got (v1.1's tabs): Free, or At a Discount. */
const getKinds = computed(() => [
    { value: 'free' as GetKind, label: __('Free') },
    { value: 'percent' as GetKind, label: __('At a Discount') },
]);

/**
 * A single-item deal's item (Buy 1 Free 1's, Buy X Get Y's item to buy, a Free item's, a Member price's), v1.1's single
 * item picker: the first of the deal's items, so a Bundle's list turned into a single-item deal keeps its first.
 */
const dealItem = computed<string>({
    get: () => form.deal_items[0] ?? '',
    set: (id) => (form.deal_items = id ? [id] : []),
});

const usesPeriods = computed<DropdownOption<VoucherUsesPeriod>[]>(() => (['total', 'day', 'week', 'month'] as VoucherUsesPeriod[]).map((period) => ({ value: period, label: usesPeriodLabel(period) })));

/**
 * Valid For (v1.1 `voucher-builder.html:278`): 7, 14, 30 or 60 Days from issue, or Fixed Dates, as tabs. A count is
 * saved as the `days` mode. To Month End stays for every Voucher: a birthday Automation's new Voucher is made here, and
 * it is the only way one gets the birthday month (ADR-041). A stored Voucher's other count shows as one more tab, as
 * v1.1 shows a birthday source's "Birthday month". Direct to Wallet has v1.1's two, Until Paused and Fixed Dates: no
 * copy is given out to count from (ADR-049).
 */
const DAY_COUNTS = [7, 14, 30, 60];
const storedDays = props.voucher?.validity.mode === 'days' && props.voucher.validity.days !== null && !DAY_COUNTS.includes(props.voucher.validity.days) ? props.voucher.validity.days : null;
type ValidFor = 'fixed' | 'month_end' | 'until_paused' | `${number}`;
const validFors = computed<{ value: ValidFor; label: string }[]>(() =>
    direct.value
        ? [
              { value: 'until_paused', label: __('Until Paused') },
              { value: 'fixed', label: __('Fixed Dates') },
          ]
        : [
              ...[...DAY_COUNTS, ...(storedDays === null ? [] : [storedDays])].sort((a, b) => a - b).map((count) => ({ value: `${count}` as ValidFor, label: count === 1 ? __('1 Day') : __(':count Days', { count }) })),
              { value: 'fixed', label: __('Fixed Dates') },
              { value: 'month_end', label: __('To Month End') },
          ],
);
const validFor = computed<ValidFor>({
    get: () => (form.validity === 'days' ? (`${form.validity_days}` as ValidFor) : form.validity),
    set: (picked: ValidFor) => {
        if (picked === 'fixed' || picked === 'month_end' || picked === 'until_paused') {
            form.validity = picked;
        } else {
            form.validity = 'days';
            form.validity_days = picked;
        }
    },
});

/**
 * When It Can Be Used (v1.1): Any Time, or Set Days and Times, one set of days with up to three times in the day (Add
 * Time). Any Time keeps what was set for a switch back, and saves neither days nor times. Not on Public Holidays is
 * apart from both.
 */
type When = 'any' | 'set';
const when = ref<When>(form.days.length > 0 || form.times.length > 0 ? 'set' : 'any');
const whenOptions = computed(() => [
    { value: 'any' as When, label: __('Any Time') },
    { value: 'set' as When, label: __('Set Days and Times') },
]);
const timed = computed(() => when.value === 'set');
/** v1.1's Add Time: up to three times. */
const MAX_TIMES = 3;
const dayOptions = EVERY_DAY.map((day) => ({ value: String(day), label: formatWeekday(day) }));
/** The day chips' choices, as the chips keep strings. */
const dayChips = computed({
    get: () => form.days.map(String),
    set: (days: string[]) => (form.days = days.map(Number)),
});

// Set Days and Times starts on v1.1's Mon–Fri, 2pm–5pm when nothing was set.
watch(timed, (now) => {
    if (now && form.times.length === 0) {
        form.days = form.days.length ? form.days : [1, 2, 3, 4, 5];
        form.times = [{ starts_at: '14:00', ends_at: '17:00' }];
    }
});

const minutesOf = (time: string): number => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
const timeOf = (minutes: number): string => `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;

/** v1.1's `addWin`: a new time starts an hour after the last one ends (by 11pm at the latest) and lasts two hours (to midnight at most). */
function addTime(): void {
    const start = Math.min(minutesOf(form.times.at(-1)?.ends_at ?? '13:00') + 60, 23 * 60);

    form.times = [...form.times, { starts_at: timeOf(start), ends_at: timeOf(Math.min(start + 120, 24 * 60)) }];
}

function removeTime(index: number): void {
    form.times = form.times.filter((_, each) => each !== index);
}

/**
 * Distribution (v1.1's step 5): Save to Catalogue, for Campaigns, Automations, Rewards, tiers and referrals to give
 * out; Redeem with Points, which Create Voucher puts on sale as a Reward in Points-to-voucher; Promo Code, a code
 * Members enter in the app (ADR-050); or Direct to Wallet, in every eligible Member's Wallet while it is active. Nothing
 * else gives out a promo or a direct Voucher. A created Voucher's way is shown, not chosen: its Rewards change in
 * Points-to-voucher; a promo one's Promo Code changes until a Member collects it.
 */
const ways = computed<{ key: string; title: string; text: string; icon: Component; why: string | null }[]>(() => [
    { key: 'catalogue', title: __('Save to Catalogue'), text: __('Give it out later in a campaign, tier or referral.'), icon: IconSend, why: null },
    { key: 'points', title: __('Redeem with Points'), text: __('Members spend points on it in the Mobile App.'), icon: IconCoins, why: null },
    { key: 'promo_code', title: __('Promo Code'), text: __('Members enter a code in the Mobile App.'), icon: IconTicket, why: null },
    { key: 'wallet', title: __('Direct to Wallet'), text: __("Goes straight into eligible members' wallets."), icon: IconWallet, why: null },
]);
const rewards = props.rewards ?? [];
/** A created Voucher's way, read only: Direct to Wallet, Promo Code, Redeem with Points while a Reward offers it, else the catalogue. */
const shownWay: VoucherDistribution =
    props.voucher?.distribution === 'wallet' || props.voucher?.distribution === 'promo_code' ? props.voucher.distribution : rewards.length > 0 ? 'points' : 'catalogue';
const way = computed<VoucherDistribution | null>(() => (creating ? form.distribution : shownWay));
/** Direct to Wallet (ADR-049): valid until paused or on fixed dates, with no copies per Member. */
const direct = computed(() => way.value === 'wallet');

/**
 * Promo Code (v1.1 `codeForm`, ADR-050): its section shows under Distribution for a promo Voucher, a created one's
 * too until a Member collects it (`locked`). A shared code is typed in capitals, anything else dropped as typed; a
 * prefix and suffix too.
 */
const promoShown = computed(() => way.value === 'promo_code' && !locked.value);
const unique = computed(() => form.promo_kind === 'unique');
const promoKinds = computed(() => [
    { value: 'shared' as VoucherPromoKind, label: __('Shared Code') },
    { value: 'unique' as VoucherPromoKind, label: __('Unique Codes') },
]);
const promoWhos = computed(() => [
    { value: 'any' as VoucherPromoWho, label: __('Any Member') },
    { value: 'new' as VoucherPromoWho, label: __('New Members Only') },
    { value: 'existing' as VoucherPromoWho, label: __('Existing Members Only') },
]);
const promoWhoHint = computed(() => ({ any: null, new: __('Joined after the code goes live.'), existing: __('Joined before the code goes live.') })[form.promo_who]);
const promoRules = computed<[string, string][]>(() => [
    [__('Where Members Enter It'), __('In the Mobile App, under Vouchers.')],
    [__('Who Can Enter It'), __('Signed in members with a verified phone number.')],
    [__('Once per Member'), __('Each member adds it once; Limits then apply.')],
    [__('Pausing'), unique.value ? __('Pausing the voucher stops every unused code.') : __('Pausing the voucher stops the code at once.')],
    [__('Wrong Codes'), __('Five in a row lock code entry for 15 minutes.')],
]);

watch(
    () => [form.promo_code, form.promo_prefix, form.promo_suffix],
    () => {
        form.promo_code = cleanCode(form.promo_code).slice(0, 16);
        form.promo_prefix = cleanCode(form.promo_prefix).slice(0, 6);
        form.promo_suffix = cleanCode(form.promo_suffix).slice(0, 6);
    },
);

/** Promo Code as set so far, for the checks, Review and the Summary. */
const promo = computed<VoucherPromo>(() => ({
    kind: form.promo_kind,
    code: form.promo_code || null,
    count: numberOf(form.promo_count),
    prefix: form.promo_prefix || null,
    suffix: form.promo_suffix || null,
    who: form.promo_who,
}));
/** v1.1's three example codes, from its fixed seed. */
const examples = computed(() => sampleCodes(3, form.promo_prefix, form.promo_suffix).join(', '));

function suggest(): void {
    form.promo_code = suggestCode(form.name, tenantName);
}

/**
 * Estimated Cost's audience for a promo Voucher (v1.1 `whoGets`): its unique codes, or the shared code's total cap;
 * none for any other.
 */
const costAudience = computed((): { n: number; who: string } | null => {
    if (way.value !== 'promo_code') {
        return null;
    }

    if (unique.value) {
        const count = promo.value.count;

        return count !== null && Number.isInteger(count) && count >= 1 && count <= MAX_CODES ? { n: count, who: __('single-use codes') } : null;
    }

    return caps.value.total === null ? null : { n: caps.value.total, who: __('uses, the total cap') };
});

/**
 * Choosing Direct to Wallet turns a count from issue into Until Paused, as no copy is given out to count from; leaving it
 * from Until Paused goes back to 30 Days (v1.1 `normalize`).
 */
watch(direct, (now) => {
    if (now && (form.validity === 'days' || form.validity === 'month_end')) {
        form.validity = 'until_paused';
    } else if (!now && form.validity === 'until_paused') {
        form.validity = 'days';
        form.validity_days = '30';
    }
});
/** Redeem with Points' presets (v1.1: 1, 2, 5, Unlimited, or Custom from 3). */
const REDEMPTIONS = ['1', '2', '5'];

/** Order Types (v1.1 `voucher-builder.html:272`): the kinds of order the POS sends, as chips; at least one. */
const orderTypeOptions = ORDER_TYPES.map((type) => ({ value: type as VoucherOrderType, label: orderTypeLabel(type) }));

/**
 * Who Can Use It (v1.1 `voucher-builder.html:265-269`): All Members, Tiers (the programme's, as chips) or Segments (a
 * tag combobox, each with its Members). A tier or Segment the Voucher names that is no longer offered still shows, to
 * be taken off.
 */
const whoOptions = computed(() => [
    { value: 'all' as VoucherWhoCanUse, label: __('All Members') },
    { value: 'tiers' as VoucherWhoCanUse, label: __('Tiers') },
    { value: 'segments' as VoucherWhoCanUse, label: __('Segments') },
]);
const audience = props.audience ?? { members: 0, tiers: [], segments: [] };
const tierOptions = computed(() => [
    ...audience.tiers.map((tier) => ({ value: tier.code, label: tier.name })),
    ...(terms?.tier_codes ?? []).filter((code) => !audience.tiers.some((tier) => tier.code === code)).map((code) => ({ value: code, label: code })),
]);
const segmentOptions = computed<DropdownOption<number>[]>(() =>
    audience.segments.map((segment) => ({
        value: segment.id,
        label: segment.name,
        sub: segment.archived ? __('Archived') : segment.members === null ? __('Not run yet') : __(':count members', { count: formatNumber(segment.members) }),
    })),
);
/** The Segments chosen that have never run: no one is in them until they do. */
const notRun = computed(() =>
    form.who_can_use === 'segments' ? audience.segments.filter((segment) => !segment.archived && segment.members === null && form.segment_ids.includes(segment.id)).map((segment) => segment.name) : [],
);

/** The hint's "N members can use it today": the Tenant's Members, or those on the tiers or in the Segments (summed, as v1.1 `whoCount`). */
const whoCount = computed(() => {
    if (form.who_can_use === 'tiers') {
        return audience.tiers.filter((tier) => form.tier_codes.includes(tier.code)).reduce((sum, tier) => sum + tier.members, 0);
    }

    if (form.who_can_use === 'segments') {
        return audience.segments.filter((segment) => form.segment_ids.includes(segment.id)).reduce((sum, segment) => sum + (segment.members ?? 0), 0);
    }

    return audience.members;
});

/** Who can use it, by name, as chosen (or as saved once issued). */
const who = computed<VoucherWhoCanUseNames>(() => {
    if (locked.value && props.voucher) {
        return props.voucher.who;
    }

    const names =
        form.who_can_use === 'tiers'
            ? form.tier_codes.map((code) => tierOptions.value.find((option) => option.value === code)?.label ?? code)
            : form.who_can_use === 'segments'
              ? form.segment_ids.map((id) => segmentOptions.value.find((option) => option.value === id)?.label ?? __('Segment :id', { id }))
              : [];

    return { kind: form.who_can_use, names };
});

/**
 * Eligible Items and Bonus Points' Applies To (v1.1 `renderItemPicker`): the items the Tenant's orders carry, under
 * their categories, each by name, or by its ID until the POS sends names. Several can be chosen (stored Vouchers have
 * lists); none is the whole bill. An item no order carries yet can be added as typed ("Use “…”").
 */
const choices = props.choices ?? { items: [], outlets: [] };
const itemOptions = computed<DropdownOption<string>[]>(() => choices.items.map((item) => ({ value: item.id, label: item.name, group: item.category ?? undefined })));
/** Each item's and outlet's name by its ID, for the texts; one with none reads as its ID. */
const names = {
    items: Object.fromEntries(choices.items.map((item) => [item.id, item.name])) as Record<string, string>,
    outlets: Object.fromEntries(choices.outlets.map((outlet) => [outlet.id, outlet.name])) as Record<string, string>,
};

/**
 * Outlets (v1.1 `outletPicker`): All Outlets, or Choose Outlets with v1.1's picker. All saves none and forgets the
 * picks; Choose with none ticked is not a Voucher Create takes (v1.1's error), though a draft keeps it.
 */
type OutletMode = 'all' | 'choose';
const outletModes = computed(() => [
    { value: 'all' as OutletMode, label: __('All Outlets') },
    { value: 'choose' as OutletMode, label: __('Choose Outlets') },
]);
const outletMode = ref<OutletMode>(form.outlet_ids.length > 0 || props.draft?.choose_outlets ? 'choose' : 'all');
const choosing = computed(() => outletMode.value === 'choose');

watch(outletMode, (mode) => {
    if (mode === 'all') {
        form.outlet_ids = [];
        outletsTouched.value = false;
    }
});

/** Choose Outlets left with none ticked says so at once (v1.1 `refreshOutletUi`), not only on Continue. */
const outletsTouched = ref(false);
const outletsError = computed(() => error('outlet_ids') ?? (outletsTouched.value ? missing(ELIGIBILITY).outlet_ids : undefined));

/** How many outlets there are to choose from: those orders carry and any picked as typed. */
const outletTotal = computed(() => choices.outlets.length + form.outlet_ids.filter((id) => !(id in names.outlets)).length);

/**
 * Copies per Member is not in v1.1's builder (V8): a stored Voucher that has one keeps the field, to change or clear,
 * and the CDP goes on enforcing it.
 */
const keptPerMember = props.voucher?.caps.perMember != null;
/** Not for Direct to Wallet, whose copies are made only as orders hold it (ADR-049): its uses per Member limit it. */
const perMemberShown = computed(() => keptPerMember && !direct.value);

// ---- The terms as they would be saved, for the Wallet Preview and the Summary.

/** Bonus points' multiplier in percent, or null until it is one the server takes. */
const multiplier = computed(() => {
    const times = Number(form.points_multiplier);

    return String(form.points_multiplier).trim() !== '' && Number.isFinite(times) && times >= 1.5 && times <= 10 && Number.isInteger(times * 2) ? Math.round(times * 100) : null;
});

/** The times as the server keeps them: by start, and none for one from 12am to midnight (all day). */
function timesOf(times: VoucherTimeWindow[]): VoucherTimeWindow[] | null {
    const sorted = [...times].sort((a, b) => a.starts_at.localeCompare(b.starts_at));

    return sorted.length === 0 || (sorted.length === 1 && sorted[0].starts_at === ALL_DAY.starts_at && sorted[0].ends_at === ALL_DAY.ends_at) ? null : sorted;
}

const preview = computed<VoucherTerms>(() => {
    if (locked.value && props.voucher) {
        return props.voucher.terms;
    }

    const amount = sen(form.amount_ringgit);
    const maxDiscount = sen(form.max_discount_ringgit);
    const minSpend = sen(form.min_spend_ringgit);
    const dealPrice = sen(form.deal_price_ringgit);
    const percent = discount.value && form.discount_type === 'percent';
    const bxgy = form.kind === 'buy_x_get_y';

    return {
        kind: form.kind,
        discount_type: discount.value ? form.discount_type : null,
        amount: !percent && !bonus.value && !lines.value && typeof amount === 'number' ? amount : null,
        percent: percent && form.percent !== '' ? Number(form.percent) : null,
        max_discount: percent && typeof maxDiscount === 'number' ? maxDiscount : null,
        // Limits' Minimum Spend, or a Free item's Minimum Subtotal.
        min_spend: (minSpendShown.value || freeItem.value) && typeof minSpend === 'number' ? minSpend : 0,
        valid_from: form.valid_from || null,
        valid_until: (form.validity !== 'until_paused' && form.valid_until) || null,
        // Choose Outlets with none ticked yet is [], which reads as no outlets, where null is every outlet.
        outlet_ids: choosing.value ? [...form.outlet_ids] : null,
        // Every type is any (null), as the server keeps it; none ticked yet is [], which reads as none.
        order_types: everyOrderType(form.order_types) ? null : [...form.order_types],
        // None chosen yet under Set Days and Times is [], which reads as no days, where null is every day.
        days: timed.value ? [...form.days].sort((a, b) => a - b) : null,
        times: timed.value ? timesOf(form.times) : null,
        not_on_public_holidays: form.not_on_public_holidays,
        menu_item_ids: !cash.value && !lines.value && form.menu_item_ids.length ? [...form.menu_item_ids] : null,
        uses_per_member: typeof uses.value === 'number' ? uses.value : null,
        uses_period: form.uses_period,
        stackable: !cash.value && form.stackable,
        points_multiplier: bonus.value ? multiplier.value : null,
        who_can_use: form.who_can_use,
        tier_codes: form.who_can_use === 'tiers' ? form.tier_codes : null,
        segment_ids: form.who_can_use === 'segments' ? form.segment_ids : null,
        // A line-level deal: one item but a Bundle's; At a Discount with no percent yet is NaN, as null is Free.
        deal_item_ids: lines.value && form.deal_items.length ? (form.kind === 'bundle' ? [...form.deal_items] : form.deal_items.slice(0, 1)) : null,
        get_item_id: bxgy && form.get_item ? form.get_item : null,
        buy_qty: bxgy ? numberOf(form.buy_qty) : null,
        get_qty: bxgy ? numberOf(form.get_qty) : null,
        get_percent: bxgy && form.get_kind === 'percent' ? (numberOf(form.get_percent) ?? Number.NaN) : null,
        deal_price: (form.kind === 'member_price' || form.kind === 'bundle') && typeof dealPrice === 'number' ? dealPrice : null,
    };
});

const validity = computed(() => (locked.value && props.voucher ? props.voucher.validity : { mode: form.validity, days: form.validity_days === '' ? null : Number(form.validity_days) }));

/** A number field as a number: null when empty, NaN when it is not one (for the checks to say so). */
const numberOf = (value: string | number): number | null => (String(value).trim() === '' ? null : Number(value));

/**
 * The one warning of the cost in Limits, the most specific first (V14): a repeatable deal at 40% or more off its units,
 * a repeatable deal with no total cap, or v1.1's Unlimited uses with no total cap.
 */
const dealNumbers = computed(() => ({
    kind: form.kind,
    buy_qty: numberOf(form.buy_qty),
    get_qty: numberOf(form.get_qty),
    get_percent: form.get_kind === 'percent' ? (numberOf(form.get_percent) ?? Number.NaN) : null,
}));
const limitsNotice = computed(() => limitsWarning({ ...dealNumbers.value, stackable: form.stackable, uses_per_member: numberOf(form.uses_per_member), cap_total: numberOf(form.cap_total) }));

/** The Voucher as set so far, which the steps' checks, Review and the Summary read (`voucherReview.ts`). */
const build = computed<VoucherBuild>(() => ({
    name: form.name,
    terms: preview.value,
    timed: timed.value,
    validity: validity.value,
    who: who.value,
    caps: caps.value,
    paused: pausable && form.paused,
    distribution: way.value,
    points: numberOf(form.points),
    redemptionsPerMember: numberOf(form.redemptions_per_member),
    redeemUntil: form.redeem_until || null,
    promo: promo.value,
    names,
}));

/** The offer in words, once it has a value. */
const offer = computed(() => buildOffer(build.value));

const dates = computed(() => datesText(preview.value, validity.value.mode));

// The Wallet Preview follows the Pause switch before it is saved, as `voucher-terms.html`'s does.
// A paused Voucher switched back on goes back to the stage the server works out for it (`resumesAs`).
const stage = computed((): VoucherStage | null => {
    if (!props.voucher) {
        return null;
    }

    return pausable ? (form.paused ? 'paused' : (props.resumesAs ?? props.voucher.stage.key)) : props.voucher.stage.key;
});

/** Each term, "Not set" until it is: once issued they are the Locked Rules, in v1.1's Title Case. */
const summary = computed<[string, string | null][]>(() => {
    const terms = preview.value;
    const rows: [string, string | null][] = [
        [__('Type'), terms ? voucherTypeLabel({ kind: terms.kind, terms }) : null],
        [__('Offer'), offer.value],
    ];

    // A line-level deal names its items in its offer (v1.1 `norm`: no Items for `ITEM_TYPES`).
    if (terms && terms.kind !== 'cash' && !isLineKind(terms.kind)) {
        rows.push([__('Items'), terms.menu_item_ids?.length ? terms.menu_item_ids.map((id) => names.items[id] ?? id).join(', ') : __('All menu items')]);
    }

    rows.push(
        [__('Who Can Use It'), whoCanUseText(who.value)],
        [__('Outlets'), outletsText.value],
        [__('Order Types'), orderTypesText.value],
        [__('Valid'), dates.value],
        [__('Valid For'), validityText(validity.value) ?? __('Until the last day')],
        [__('When'), whenText.value],
    );

    // Money off's (v1.1 `minSpendAsked`); a Free item's Minimum Subtotal is in its offer.
    if (terms && terms.kind !== 'cash' && !isLineKind(terms.kind)) {
        rows.push([__('Minimum Spend'), terms.min_spend > 0 ? formatMoney(terms.min_spend, 'MYR') : __('None')]);
    }

    rows.push([__('Uses per Member'), terms ? usesText(terms) : null]);

    if (terms && terms.kind !== 'cash') {
        rows.push([__('Stackable'), terms.stackable ? __('Can be used with other vouchers on the same order') : __('Not with other vouchers')]);
    }

    rows.push([__('Distribution'), shownDistribution.value]);

    return rows;
});

const outletsText = computed(() => (preview.value?.outlet_ids?.length ? preview.value.outlet_ids.map((id) => names.outlets[id] ?? id).join(', ') : __('All outlets')));
const orderTypesText = computed(() => orderTypesOf(preview.value?.order_types ?? null));
/** Usable at (v1.1's channel cards): the Mobile App alone, as the app is where Vouchers are used (PD-2). */
const usableAt = computed(() => __('Mobile App'));
/** When a copy can be used (v1.1 `whenText`): its days and times, or Any time, and not on public holidays. */
const whenText = computed(() => whenTextOf(preview.value));

/**
 * A created Voucher's Distribution, read only: the Rewards that offer it for points, by name and price, its Promo Code
 * (as set, until a Member collects it), or the catalogue.
 */
const shownDistribution = computed(() => {
    if (shownWay === 'promo_code') {
        return promoText(locked.value ? (props.voucher?.promo ?? null) : promo.value);
    }

    return shownWay === 'points'
        ? __('Redeem with points (:rewards)', { rewards: rewards.map((reward) => __(':name, :points points', { name: reward.name, points: formatNumber(reward.points) })).join('; ') })
        : distributionName(shownWay);
});

/** The Summary's Distribution row: the way, then Redeem with Points' price and redemptions per Member (v1.1 `distRow`). */
const distributionSub = computed(() => {
    if (way.value === 'promo_code') {
        return promoSub(locked.value ? (props.voucher?.promo ?? null) : promo.value);
    }

    if (way.value !== 'points' || !creating) {
        return '';
    }

    const points = numberOf(form.points);
    const per = numberOf(form.redemptions_per_member);

    return [
        points !== null && points > 0 ? __(':points points', { points: formatNumber(points) }) : __('Points not set'),
        per === null ? __('unlimited') : __(':count per member', { count: Number.isFinite(per) ? formatNumber(per) : '?' }),
    ].join(', ');
});

// ---- Saving.

/**
 * The step bar's word on the work (v1.1 `syncSt`): a new Voucher is "Not saved yet" until Save as Draft; a draft is
 * "Draft saved" until changed again. Edit Terms says whether anything changed.
 */
const { state: saveState, label: unsavedText } = useUnsaved(() => form.isDirty);
const saveStateText = computed(() => {
    if (!creating) {
        return unsavedText.value;
    }

    return !drafted ? __('Not saved yet') : form.isDirty ? __('Unsaved changes') : __('Draft saved');
});

// ---- Steps (v1.1's six, VC-19): an issued Voucher's few changes stay on one card.

const stepped = !locked.value;
const ELIGIBILITY = ELIGIBILITY_STEP;
const LIMITS = LIMITS_STEP;
const DISTRIBUTION = DISTRIBUTION_STEP;
const REVIEW = REVIEW_STEP;
/** A step named in the address (`?step=`, the Draft page's Step N), which opens with its errors showing (v1.1). */
const named = /[?&]step=[0-5](&|$)/.test(usePage().url);
const step = ref(stepped ? Math.min(Math.max(props.step ?? 0, 0), REVIEW) : 0);
const steps = computed(() => [__('Offer'), __('Eligibility'), __('Schedule'), __('Limits'), __('Distribution'), __('Review')]);
// The stepper and the footer number the step, so its title does not, and no step has a caption (VC-17).
const questions = computed(() => [
    __('What Kind of Offer Is It?'),
    __('Who Can Use It, and Where?'),
    __('When Can It Be Used?'),
    __('How Much of It Can Be Used?'),
    __('How Do Members Get It?'),
    creating ? __('Review and Create') : __('Review and Save'),
]);
/**
 * v1.1 titles the section Minimum Spend and Uses only for money off (`MONEY_OFF`), else Uses. A stored Bonus Points
 * Voucher with a Minimum Spend keeps the field under Uses (`minSpendShown`).
 */
const usesTitle = computed(() => (form.kind === 'discount' ? __('Minimum Spend and Uses') : __('Uses')));

/** The step each field the server checks is set on, so its error marks the step and a failed save goes there. */
const STEP_OF: Record<string, number> = {
    name: 0, kind: 0, discount_type: 0, amount: 0, percent: 0, max_discount: 0, points_multiplier: 0,
    deal_item_ids: 0, get_item_id: 0, buy_qty: 0, get_qty: 0, get_percent: 0, get_kind: 0, deal_price: 0,
    who_can_use: 1, tier_codes: 1, segment_ids: 1, menu_item_ids: 1, outlet_ids: 1, order_types: 1,
    validity: 2, validity_days: 2, valid_from: 2, valid_until: 2, days: 2, times: 2, not_on_public_holidays: 2,
    min_spend: 3, cap_total: 3, cap_per_member: 3, daily_cap_per_outlet: 3, uses_per_member: 3, uses_period: 3, stackable: 3, paused: 3,
    distribution: 4, points: 4, redemptions_per_member: 4, redeem_until: 4,
    promo_kind: 4, promo_code: 4, promo_count: 4, promo_prefix: 4, promo_suffix: 4, promo_who: 4,
};
/** A Free item's Minimum Subtotal is on the Offer step; every other Minimum Spend on Limits. */
const stepOf = (field: string): number => (field.split('.')[0] === 'min_spend' ? minSpendStep(form.kind) : (STEP_OF[field.split('.')[0]] ?? 0));

// Every step of a created Voucher has been filled in; a draft's up to its step (v1.1); a new one's are visited in turn.
const visited = ref(new Set<number>(creating ? Array.from({ length: step.value + 1 }, (_, index) => index) : [0, 1, 2, 3, 4, 5]));
/** The steps Continue was pressed on: their missing fields say so, as the prototype's do. */
const tried = ref(new Set<number>(named ? [step.value] : []));

/** What a step still needs before the server would take it, by field. */
const missing = (index: number): Record<string, string> => buildMissing(build.value, index);

const serverErrorSteps = computed(() => new Set(Object.keys(form.errors).map(stepOf)));
const incomplete = (index: number): boolean => Object.keys(missing(index)).length > 0 || serverErrorSteps.value.has(index);
const ready = computed(() => SET_STEPS.every((index) => !incomplete(index)));

const stepStates = computed(() =>
    steps.value.map((label, index): { label: string; state: StepState } => ({
        label,
        state: visited.value.has(index) && index !== REVIEW && incomplete(index) ? 'miss' : index < step.value || visited.value.has(index) ? 'done' : '',
    })),
);

/** A cap as a whole number, null when empty or not yet one. */
function capNumber(value: string | number): number | null {
    const number = whole(value);

    return typeof number === 'number' && Number.isInteger(number) && number > 0 ? number : null;
}

const caps = computed(() => ({ total: capNumber(form.cap_total), perMember: perMemberShown.value ? capNumber(form.cap_per_member) : null, perOutletDaily: capNumber(form.daily_cap_per_outlet) }));

/**
 * The Summary rail's dots (v1.1 `stepDot`): done once a step is complete, missing once visited or tried and left.
 * Eligibility has nothing required, so it is set once seen (v1.1: a new Voucher starts at 1 of 5 set).
 */
const dots = computed(() =>
    SET_STEPS.map((index): StepDot => {
        if (index === ELIGIBILITY && !visited.value.has(index)) {
            return '';
        }

        return !incomplete(index) ? 'done' : (visited.value.has(index) || tried.value.has(index)) && index !== step.value ? 'miss' : '';
    }),
);

function go(index: number): void {
    step.value = index;
    visited.value = new Set([...visited.value, index]);
}

async function next(): Promise<void> {
    tried.value = new Set([...tried.value, step.value]);

    if (Object.keys(missing(step.value)).length > 0) {
        await nextTick();
        document.querySelector('[data-test="voucher-form"] .fld-err')?.scrollIntoView({ block: 'center' });

        return;
    }

    go(step.value + 1);
}

/** The server's error for a field, else what its step still needs once Continue was pressed there. */
function error(key: string): string | undefined {
    const errors = form.errors as Record<string, string | undefined>;
    const server = errors[key] ?? Object.entries(errors).find(([field]) => field.startsWith(`${key}.`))?.[1];

    return server ?? (stepped && tried.value.has(stepOf(key)) ? missing(stepOf(key))[key] : undefined);
}

/** Review's rows (v1.1 `reviewRows`), as the Draft page shows them too; a created Voucher's Distribution, read only. */
const reviewRows = computed(() =>
    reviewRowsOf(build.value, form.errors).map((row) => (row.step === DISTRIBUTION && !creating ? { ...row, value: shownDistribution.value, miss: false } : row)),
);

/** Review's row with something missing goes to its step, its errors showing. */
function fix(index: number): void {
    tried.value = new Set([...tried.value, index]);
    go(index);
}

/** What a save sends: the name and caps, and before the first issue every term; Create also how Members get it. */
function payload(extra: Record<string, unknown> = {}) {
    return form.transform((data) => {
        const percent = data.kind === 'discount' && data.discount_type === 'percent';
        const points = data.kind === 'bonus_points';
        const deal = isLineKind(data.kind);
        const bxgy = data.kind === 'buy_x_get_y';

        return {
            name: data.name,
            cap_total: whole(data.cap_total),
            // Only a stored Voucher's, whose field it keeps (V8); none for the rest.
            cap_per_member: perMemberShown.value ? whole(data.cap_per_member) : null,
            daily_cap_per_outlet: whole(data.daily_cap_per_outlet),
            ...(pausable ? { paused: data.paused } : {}),
            // Opened from a Campaign or an Automation builder, Create goes back to it, from a draft too.
            ...(opener && creating ? { handoff: opener } : {}),
            ...(creating
                ? {
                      distribution: data.distribution,
                      points: data.distribution === 'points' ? whole(data.points) : null,
                      redemptions_per_member: data.distribution === 'points' ? whole(data.redemptions_per_member) : null,
                      redeem_until: data.distribution === 'points' ? data.redeem_until || null : null,
                  }
                : {}),
            // Promo Code, until a Member collects it (a created promo Voucher's too): the shared code, or the unique codes' count and affixes.
            ...(promoShown.value
                ? {
                      promo_kind: data.promo_kind,
                      promo_code: data.promo_kind === 'shared' ? data.promo_code || null : null,
                      promo_count: data.promo_kind === 'unique' ? whole(data.promo_count) : null,
                      promo_prefix: data.promo_kind === 'unique' ? data.promo_prefix || null : null,
                      promo_suffix: data.promo_kind === 'unique' ? data.promo_suffix || null : null,
                      promo_who: data.promo_who,
                  }
                : {}),
            ...(locked.value
                ? {}
                : {
                      kind: data.kind,
                      discount_type: data.kind === 'discount' ? data.discount_type : null,
                      amount: percent || points || deal ? null : sen(data.amount_ringgit),
                      percent: percent ? data.percent : null,
                      max_discount: percent ? sen(data.max_discount_ringgit) : null,
                      // What staff typed when it is not a multiplier the server takes, for it to say so.
                      points_multiplier: points ? (multiplier.value ?? data.points_multiplier) : null,
                      // A Free item's Minimum Subtotal may be left empty (none).
                      min_spend: minSpendShown.value ? (sen(data.min_spend_ringgit) ?? 0) : data.kind === 'free_item' ? sen(data.min_spend_ringgit) : 0,
                      menu_item_ids: data.kind === 'cash' || deal ? [] : data.menu_item_ids,
                      ...(deal
                          ? {
                                deal_item_ids: data.kind === 'bundle' ? data.deal_items : data.deal_items.slice(0, 1),
                                get_item_id: bxgy ? data.get_item || null : null,
                                buy_qty: bxgy ? whole(data.buy_qty) : null,
                                get_qty: bxgy ? whole(data.get_qty) : null,
                                get_percent: bxgy && data.get_kind === 'percent' ? whole(data.get_percent) : null,
                                // At a Discount, which a draft keeps with no percent yet.
                                get_kind: bxgy ? data.get_kind : null,
                                deal_price: data.kind === 'member_price' || data.kind === 'bundle' ? sen(data.deal_price_ringgit) : null,
                            }
                          : {}),
                      validity: data.validity,
                      validity_days: data.validity === 'days' ? whole(data.validity_days) : null,
                      valid_from: data.valid_from,
                      // Until Paused has no last day.
                      valid_until: data.validity === 'until_paused' ? null : data.valid_until,
                      // All Outlets saves none; Choose Outlets its picks, none yet kept by a draft as [].
                      outlet_ids: choosing.value ? data.outlet_ids : null,
                      order_types: data.order_types,
                      // Any Time saves neither days nor times; the server keeps one from 12am to midnight as all day.
                      days: timed.value ? data.days : [],
                      times: timed.value ? data.times : null,
                      not_on_public_holidays: data.not_on_public_holidays,
                      uses_per_member: whole(data.uses_per_member),
                      uses_period: data.uses_period,
                      stackable: data.kind !== 'cash' && data.stackable,
                      who_can_use: data.who_can_use,
                      tier_codes: data.who_can_use === 'tiers' ? data.tier_codes : null,
                      segment_ids: data.who_can_use === 'segments' ? data.segment_ids : null,
                  }),
            ...extra,
        };
    });
}

/**
 * Create Voucher, from a new one or a draft (live at once, ADR-041 §3), or Save Changes. Opened from a Campaign or an
 * Automation builder, Create comes back here as the done card (W8), replacing the builder in the tab's history, so Close
 * Tab can close the tab it opened.
 */
function save(): void {
    const data = payload();

    // A failed save opens the first step the server found something on.
    const onError = (errors: Record<string, string>): void => {
        if (stepped && Object.keys(errors).length > 0) {
            fix(Math.min(...Object.keys(errors).map(stepOf)));
        }
    };

    if (props.voucher) {
        data.put(`/vouchers/${props.voucher.id}`, { preserveScroll: true, onError, replace: drafted && opener !== null });
    } else {
        data.post('/vouchers', { onError, replace: opener !== null });
    }
}

/**
 * Save as Draft (v1.1 `saveAsDraft`): the Voucher as it is so far, at its step, staying in the builder; the server's
 * toast says where the draft is. Saved, the builder opens again on the draft (its own address), "Draft saved".
 */
function saveDraft(): void {
    const data = payload({ step: step.value });
    // Kept as it is on an error; on success, the builder again on the draft as saved.
    const options = { preserveScroll: true, preserveState: 'errors' as const };

    if (props.voucher) {
        data.put(`/vouchers/${props.voucher.id}/draft`, options);
    } else {
        data.post('/vouchers/drafts', options);
    }
}
</script>

<template>
    <CdpLayout :title="title" :back-href="back" :trail="{ list: __('All Vouchers'), href: '/vouchers', kind: __('Voucher'), tile: 'vch', icon: IconTicket }">
        <BuilderBar v-if="!stepped && voucher">
            <template #left>
                <span class="id-tile id-tile--vch" aria-hidden="true"><IconTicket /></span>
                <b class="bbar-name" data-test="bar-name">{{ voucher.name }}</b>
                <span class="bbar-meta">
                    <span v-if="stage" class="status-chip" :class="voucherStageTone(stage)" data-test="bar-stage">{{ voucherStageLabel(stage) }}</span>
                    <span class="bbar-m">{{
                        voucher.distribution === 'wallet'
                            ? __('In members\' Wallets, :count copies made', { count: formatNumber(voucher.counts.issued) })
                            : __(':count already issued', { count: formatNumber(voucher.counts.issued) })
                    }}</span>
                </span>
            </template>
            <span class="save-state" :data-state="saveState" data-test="save-state">{{ saveStateText }}</span>
            <Link :href="back" class="page-btn page-btn--sec page-btn--sm" data-test="cancel">{{ __('Cancel') }}</Link>
            <button type="submit" form="voucher-form" class="page-btn page-btn--sm" :disabled="form.processing" data-test="save-voucher">{{ __('Apply Changes') }}</button>
        </BuilderBar>

        <p v-if="locked && voucher" class="form-note" data-test="locked-notice">
            <IconInfoCircle aria-hidden="true" />
            <template v-if="voucher.distribution === 'wallet'">
                {{ __('In members\' Wallets, so its terms are fixed: Members have it on them. The name and caps change from now on; duplicate it to change the terms.') }}
            </template>
            <template v-else>
                {{
                    __('Issued :count times, so its terms are fixed: Members hold copies on them. The name and caps change from now on; duplicate it to change the terms.', {
                        count: formatNumber(voucher.counts.issued),
                    })
                }}
            </template>
        </p>

        <!-- v1.1's bar: a new Voucher or a draft says how it is saved and offers Save as Draft; Edit Terms, Cancel. -->
        <StepBar v-if="stepped" :steps="stepStates" :current="step" @go="go">
            <span class="save-state" :data-state="saveState" data-test="save-state">{{ saveStateText }}</span>
            <button v-if="creating" type="button" class="page-btn page-btn--sec page-btn--sm" :disabled="form.processing" data-test="save-draft" @click="saveDraft">
                {{ __('Save as Draft') }}
            </button>
            <Link v-else :href="back" class="page-btn page-btn--sec page-btn--sm" data-test="cancel">{{ __('Cancel') }}</Link>
        </StepBar>

        <div class="@container">
            <div class="bld">
                <div class="bld-work">
                    <Panel
                        panel-class="list-card form-card"
                        :title="stepped ? questions[step] : voucher?.name"
                        :data-step="stepped ? step + 1 : undefined"
                    >
                        <form id="voucher-form" data-test="voucher-form" novalidate @submit.prevent="stepped && step < REVIEW ? next() : save()">
                            <FormSection v-if="!stepped || step === 0" :title="__('Voucher Name')" :description="__('Shown in the member\'s wallet and in reports.')">
                                <FormField :label="__('Voucher Name')" for="name" bare :error="error('name')">
                                    <input
                                        id="name"
                                        v-model="form.name"
                                        class="inp"
                                        required
                                        maxlength="100"
                                        autocomplete="off"
                                        :aria-invalid="!!error('name') || undefined"
                                        data-test="voucher-name"
                                    />
                                </FormField>
                            </FormSection>

                            <FormSection v-if="stepped && step === 0" :title="__('Voucher Type')">
                                <div class="ogrid" role="radiogroup" :aria-label="__('Voucher Type')">
                                    <label v-for="type in types" :key="type.key" class="ochip" :class="{ on: tile === type.key }" :data-test="`kind-${type.key}`">
                                        <input v-model="tile" type="radio" name="kind" :value="type.key" class="sr-only" />
                                        <span class="ochip-top">
                                            <b><span class="ochip-ic" aria-hidden="true"><component :is="type.icon" :size="14" /></span>{{ type.title }}</b>
                                            <i class="ochip-rad" aria-hidden="true" />
                                        </span>
                                        <span>{{ type.text }}</span>
                                    </label>
                                </div>
                                <p v-if="error('kind')" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ error('kind') }}</p>
                            </FormSection>

                            <template v-if="stepped && step === 0">
                                <FormSection v-if="cash" :title="__('Voucher Details')" :description="__('A payment on the bill after tax, beside the order\'s other payments. Several can pay one order.')">
                                    <FormField :label="__('Value')" for="amount" :error="error('amount')">
                                        <div class="w-44 max-w-full">
                                            <AffixInput id="amount" v-model="form.amount_ringgit" prefix="RM" min="0.01" step="0.01" :invalid="!!error('amount')" data-test="amount" />
                                        </div>
                                    </FormField>
                                </FormSection>

                                <FormSection
                                    v-else-if="bonus"
                                    :title="__('Voucher Details')"
                                    :description="__('Extra points on the order once it is completed, at the base rate, whatever the Member\'s tier: ×2 is one more point for each one the order earns at the base rate. Only orders that earn points can use it.')"
                                >
                                    <FormField :label="__('Points Multiplier')" :error="error('points_multiplier')">
                                        <PresetNumber
                                            v-model="form.points_multiplier"
                                            :presets="MULTIPLIERS"
                                            custom-default="6"
                                            :unlimited="false"
                                            min="1.5"
                                            step="0.5"
                                            :preset-label="(preset: string) => `${preset}x`"
                                            :unit="__('x points')"
                                            :label="__('Points Multiplier')"
                                            :invalid="!!error('points_multiplier')"
                                            test-id="points-multiplier"
                                        />
                                    </FormField>
                                    <!-- v1.1's Applies To, on the Offer step: the items the bonus is on, several here; none for the order. -->
                                    <FormField
                                        :label="__('Applies To')"
                                        :hint="form.menu_item_ids.length ? __('The bonus is on these items\' share of the order.') : __('All menu items.')"
                                        :error="error('menu_item_ids')"
                                    >
                                        <TagCombobox
                                            v-model="form.menu_item_ids"
                                            :options="itemOptions"
                                            :button-label="__('Add Items')"
                                            :search-placeholder="__('Search items or categories')"
                                            :aria-label="__('Applies To')"
                                            :invalid="!!error('menu_item_ids')"
                                            allow-new
                                            test-id="bonus-items"
                                        />
                                    </FormField>
                                </FormSection>

                                <!-- v1.1's `benefitForm` for the line-level deals (voucher-builder.html:213-228): each names its own
                                     items with v1.1's item picker, one (w-m, 290px) or a Bundle's several. No menu prices, so no
                                     "Menu price" or "Usual price" hint. -->
                                <FormSection v-else-if="lines" :title="__('Voucher Details')" data-test="deal">
                                    <FormField v-if="form.kind === 'buy_1_free_1'" :label="__('Item')" for="deal_item" :hint="__('The free one is the same item.')" :error="error('deal_item_ids')">
                                        <div class="w-[290px] max-w-full">
                                            <Dropdown
                                                id="deal_item"
                                                v-model="dealItem"
                                                :options="itemOptions"
                                                :aria-label="__('Item')"
                                                :placeholder="__('Choose an item')"
                                                :search-placeholder="__('Search items or categories')"
                                                searchable
                                                allow-new
                                                class="w-full"
                                                :invalid="!!error('deal_item_ids')"
                                                test-id="deal-item"
                                            />
                                        </div>
                                    </FormField>

                                    <template v-else-if="form.kind === 'buy_x_get_y'">
                                        <!-- v1.1's `frow`s: Buy (Qty) at w-xs (104px) and its item; Get (Qty) and its item. -->
                                        <div class="flex flex-wrap gap-x-3 gap-y-3.5">
                                            <FormField :label="__('Buy (Qty)')" for="buy_qty" :error="error('buy_qty')" class="w-[104px]">
                                                <input id="buy_qty" v-model="form.buy_qty" class="inp" type="number" min="1" max="99" step="1" :aria-invalid="!!error('buy_qty') || undefined" data-test="buy-qty" />
                                            </FormField>
                                            <FormField :label="__('Of Item')" for="deal_item" :error="error('deal_item_ids')" class="w-[290px] max-w-full">
                                                <Dropdown
                                                    id="deal_item"
                                                    v-model="dealItem"
                                                    :options="itemOptions"
                                                    :aria-label="__('Item to Buy')"
                                                    :placeholder="__('Choose an item')"
                                                    :search-placeholder="__('Search items or categories')"
                                                    searchable
                                                    allow-new
                                                    class="w-full"
                                                    :invalid="!!error('deal_item_ids')"
                                                    test-id="deal-item"
                                                />
                                            </FormField>
                                        </div>
                                        <div class="flex flex-wrap gap-x-3 gap-y-3.5">
                                            <FormField :label="__('Get (Qty)')" for="get_qty" :error="error('get_qty')" class="w-[104px]">
                                                <input id="get_qty" v-model="form.get_qty" class="inp" type="number" min="1" max="99" step="1" :aria-invalid="!!error('get_qty') || undefined" data-test="get-qty" />
                                            </FormField>
                                            <FormField :label="__('Of Item')" for="get_item" :error="error('get_item_id')" class="w-[290px] max-w-full">
                                                <Dropdown
                                                    id="get_item"
                                                    v-model="form.get_item"
                                                    :options="itemOptions"
                                                    :aria-label="__('Item They Get')"
                                                    :placeholder="__('Choose an item')"
                                                    :search-placeholder="__('Search items or categories')"
                                                    searchable
                                                    allow-new
                                                    class="w-full"
                                                    :invalid="!!error('get_item_id')"
                                                    test-id="get-item"
                                                />
                                            </FormField>
                                        </div>
                                        <SegmentedSwitch v-model="form.get_kind" :options="getKinds" :aria-label="__('The Items They Get')" class="self-start" data-test="get-kind" />
                                        <FormField v-if="form.get_kind === 'percent'" :label="__('Discount on the Items They Get')" for="get_percent" :error="error('get_percent')">
                                            <div class="w-44 max-w-full">
                                                <AffixInput id="get_percent" v-model="form.get_percent" suffix="%" min="1" max="99" step="1" :invalid="!!error('get_percent')" data-test="get-percent" />
                                            </div>
                                        </FormField>
                                    </template>

                                    <template v-else-if="form.kind === 'free_item'">
                                        <FormField :label="__('Free Item')" for="deal_item" :error="error('deal_item_ids')">
                                            <div class="w-[290px] max-w-full">
                                                <Dropdown
                                                    id="deal_item"
                                                    v-model="dealItem"
                                                    :options="itemOptions"
                                                    :aria-label="__('Free Item')"
                                                    :placeholder="__('Choose an item')"
                                                    :search-placeholder="__('Search items or categories')"
                                                    searchable
                                                    allow-new
                                                    class="w-full"
                                                    :invalid="!!error('deal_item_ids')"
                                                    test-id="deal-item"
                                                />
                                            </div>
                                        </FormField>
                                        <FormField
                                            :label="__('Minimum Subtotal')"
                                            for="min_spend"
                                            optional
                                            :hint="__('Before tax and service charge, not counting the free item.')"
                                            :error="error('min_spend')"
                                        >
                                            <div class="w-44 max-w-full">
                                                <AffixInput id="min_spend" v-model="form.min_spend_ringgit" prefix="RM" min="0" step="0.01" :placeholder="__('None')" :invalid="!!error('min_spend')" data-test="min-subtotal" />
                                            </div>
                                        </FormField>
                                    </template>

                                    <template v-else-if="form.kind === 'member_price'">
                                        <FormField :label="__('Item')" for="deal_item" :error="error('deal_item_ids')">
                                            <div class="w-[290px] max-w-full">
                                                <Dropdown
                                                    id="deal_item"
                                                    v-model="dealItem"
                                                    :options="itemOptions"
                                                    :aria-label="__('Item')"
                                                    :placeholder="__('Choose an item')"
                                                    :search-placeholder="__('Search items or categories')"
                                                    searchable
                                                    allow-new
                                                    class="w-full"
                                                    :invalid="!!error('deal_item_ids')"
                                                    test-id="deal-item"
                                                />
                                            </div>
                                        </FormField>
                                        <FormField :label="__('Member Price')" for="deal_price" :error="error('deal_price')">
                                            <div class="w-44 max-w-full">
                                                <AffixInput id="deal_price" v-model="form.deal_price_ringgit" prefix="RM" min="0.01" step="0.01" :invalid="!!error('deal_price')" data-test="deal-price" />
                                            </div>
                                        </FormField>
                                    </template>

                                    <template v-else>
                                        <FormField :label="__('Bundle Price')" for="deal_price" :error="error('deal_price')">
                                            <div class="w-44 max-w-full">
                                                <AffixInput id="deal_price" v-model="form.deal_price_ringgit" prefix="RM" min="0.01" step="0.01" :invalid="!!error('deal_price')" data-test="deal-price" />
                                            </div>
                                        </FormField>
                                        <FormField :label="__('Items Included')" :error="error('deal_item_ids')">
                                            <TagCombobox
                                                v-model="form.deal_items"
                                                :options="itemOptions"
                                                :button-label="__('Add Item')"
                                                :search-placeholder="__('Search items or categories')"
                                                :aria-label="__('Items Included')"
                                                :invalid="!!error('deal_item_ids')"
                                                allow-new
                                                test-id="bundle-items"
                                            />
                                        </FormField>
                                    </template>
                                </FormSection>

                                <FormSection v-else :title="__('Voucher Details')" :description="__('Off the whole bill, or off the items chosen in Eligibility, before tax. One per order, unless it is stackable.')">
                                    <FormField
                                        v-if="form.discount_type === 'amount'"
                                        :label="__('Amount Off')"
                                        for="amount"
                                        :hint="__('Set a minimum spend in Limits to keep it off very small orders.')"
                                        :error="error('amount')"
                                    >
                                        <div class="w-44 max-w-full">
                                            <AffixInput id="amount" v-model="form.amount_ringgit" prefix="RM" min="0.01" step="0.01" :invalid="!!error('amount')" data-test="amount" />
                                        </div>
                                    </FormField>
                                    <template v-else>
                                        <FormField :label="__('Discount')" for="percent" :error="error('percent')">
                                            <div class="w-44 max-w-full">
                                                <AffixInput id="percent" v-model="form.percent" suffix="%" min="1" max="100" step="1" :invalid="!!error('percent')" data-test="percent" />
                                            </div>
                                        </FormField>
                                        <FormField :label="__('Maximum Discount per Order')" for="max_discount" optional :error="error('max_discount')">
                                            <div class="w-44 max-w-full">
                                                <AffixInput
                                                    id="max_discount"
                                                    v-model="form.max_discount_ringgit"
                                                    prefix="RM"
                                                    min="0.01"
                                                    step="0.01"
                                                    :placeholder="__('No maximum')"
                                                    :invalid="!!error('max_discount')"
                                                    data-test="max-discount"
                                                />
                                            </div>
                                        </FormField>
                                        <p v-if="uncapped" class="form-note form-note--warn" data-test="uncapped-notice">
                                            <IconAlertTriangle aria-hidden="true" />{{ __('At 40% or more with no maximum, a large group order has no ceiling on the discount.') }}
                                        </p>
                                    </template>
                                </FormSection>
                            </template>

                            <template v-if="stepped && step === ELIGIBILITY">
                                <FormSection :title="__('Who Can Use It')">
                                    <SegmentedSwitch v-model="form.who_can_use" :options="whoOptions" :aria-label="__('Who Can Use It')" class="self-start" data-test="who-can-use" />
                                    <FormField v-if="form.who_can_use === 'tiers'" :label="__('Tiers')" bare :error="error('tier_codes')">
                                        <ChoiceChips v-model="form.tier_codes" :options="tierOptions" :label="__('Tiers')" :invalid="!!error('tier_codes')" test-id="who-tiers" />
                                    </FormField>
                                    <FormField v-if="form.who_can_use === 'segments'" :label="__('Segments')" bare :error="error('segment_ids')">
                                        <TagCombobox
                                            v-model="form.segment_ids"
                                            :options="segmentOptions"
                                            :button-label="__('Add a Segment')"
                                            :search-placeholder="__('Search segments by name')"
                                            :aria-label="__('Segments')"
                                            :invalid="!!error('segment_ids')"
                                            test-id="who-segments"
                                        />
                                    </FormField>
                                    <p class="fld-hint" data-test="who-count">{{ __(':count members can use it today.', { count: formatNumber(whoCount) }) }}</p>
                                    <p v-if="notRun.length" class="form-note form-note--warn" data-test="who-not-run">
                                        <IconAlertTriangle aria-hidden="true" />{{
                                            notRun.length === 1
                                                ? __(':name hasn\'t run yet, so no one in it can use the Voucher until it runs.', { name: notRun[0] })
                                                : __(':names haven\'t run yet, so no one in them can use the Voucher until they run.', { names: notRun.join(', ') })
                                        }}
                                    </p>
                                </FormSection>

                                <!-- v1.1's item picker: Bonus Points names its items in Applies To, a line-level deal its own, on the Offer step. -->
                                <FormSection v-if="!cash && !bonus && !lines" :title="__('Eligible Items')">
                                    <FormField
                                        :label="__('Eligible Items')"
                                        bare
                                        :hint="form.menu_item_ids.length ? __('It comes off these items\' lines only.') : __('All menu items.')"
                                        :error="error('menu_item_ids')"
                                    >
                                        <TagCombobox
                                            v-model="form.menu_item_ids"
                                            :options="itemOptions"
                                            :button-label="__('Add Items')"
                                            :search-placeholder="__('Search items or categories')"
                                            :aria-label="__('Eligible Items')"
                                            :invalid="!!error('menu_item_ids')"
                                            allow-new
                                            test-id="menu-items"
                                        />
                                    </FormField>
                                </FormSection>

                                <FormSection :title="__('Outlets')">
                                    <SegmentedSwitch v-model="outletMode" :options="outletModes" :aria-label="__('Outlets')" class="self-start" data-test="outlet-mode" />
                                    <FormField v-if="choosing" :label="__('Outlets')" bare :error="outletsError">
                                        <OutletPicker
                                            v-model="form.outlet_ids"
                                            :options="choices.outlets"
                                            :invalid="!!outletsError"
                                            test-id="outlets"
                                            @update:model-value="outletsTouched = true"
                                        />
                                    </FormField>
                                </FormSection>

                                <FormSection :title="__('Order Types')">
                                    <FormField :label="__('Order Types')" bare :error="error('order_types')">
                                        <ChoiceChips v-model="form.order_types" :options="orderTypeOptions" :label="__('Order Types')" :invalid="!!error('order_types')" test-id="order-type" />
                                    </FormField>
                                </FormSection>

                                <!-- v1.1's channel cards: the Mobile App alone, fixed on (PD-2), as Vouchers are used there. -->
                                <FormSection :title="__('Usable at')">
                                    <div class="chgrid" role="group" :aria-label="__('Usable at')" data-test="usable-at">
                                        <button type="button" class="mchip mchip--card on" aria-pressed="true" disabled data-test="usable-at-app">
                                            <span class="mchip-top">
                                                <span class="mchip-l">
                                                    <span class="mchip-box" aria-hidden="true"><IconCheck :size="11" :stroke-width="2.8" /></span>
                                                    <b>{{ usableAt }}</b>
                                                </span>
                                                <span class="mchip-ic" aria-hidden="true"><IconDeviceMobile :size="14" /></span>
                                            </span>
                                        </button>
                                    </div>
                                    <p class="fld-hint">{{ __('Members use Vouchers in the Mobile App.') }}</p>
                                </FormSection>
                            </template>

                            <template v-if="stepped && step === 2">
                                <FormSection :title="__('Valid For')" :description="__('Counted from the day a member gets it, or fixed dates.')">
                                    <FormField :label="__('Valid For')" bare :error="error('validity') ?? error('validity_days')">
                                        <SegmentedSwitch v-model="validFor" :options="validFors" :aria-label="__('Valid For')" class="self-start" data-test="valid-for" />
                                    </FormField>
                                    <div class="fld-pair">
                                        <FormField :label="__('From')" for="valid_from" :error="error('valid_from')">
                                            <DateField id="valid_from" :label="__('From')" v-model="form.valid_from" class="w-full" :aria-invalid="!!error('valid_from') || undefined" data-test="valid-from" />
                                        </FormField>
                                        <FormField
                                            v-if="form.validity !== 'until_paused'"
                                            :label="form.validity === 'fixed' ? __('Until') : __('Last Day to Issue')"
                                            for="valid_until"
                                            :error="error('valid_until')"
                                        >
                                            <DateField
                                                id="valid_until"
                                                :label="form.validity === 'fixed' ? __('Until') : __('Last Day to Issue')"
                                                v-model="form.valid_until"
                                                class="w-full"
                                                :aria-invalid="!!error('valid_until') || undefined"
                                                data-test="valid-until"
                                            />
                                        </FormField>
                                    </div>
                                    <p v-if="!direct" class="fld-hint">{{ __('Campaigns, Automations and Rewards can give it out between the first and last days.') }}</p>
                                </FormSection>

                                <FormSection :title="__('When It Can Be Used')">
                                    <SegmentedSwitch v-model="when" :options="whenOptions" :aria-label="__('When It Can Be Used')" class="self-start" data-test="when" />
                                    <template v-if="timed">
                                        <FormField :label="__('Days')" bare :error="error('days')">
                                            <ChoiceChips v-model="dayChips" :options="dayOptions" :label="__('Days')" :invalid="!!error('days')" test-id="days" />
                                        </FormField>
                                        <FormField :label="__('Times')" bare :error="error('times')">
                                            <div class="time-windows" data-test="times">
                                                <div v-for="(window, index) in form.times" :key="index" class="time-window" :data-test="`time-${index}`">
                                                    <FormField :label="__('From')" :for="`time-${index}-from`">
                                                        <TimeField
                                                            :id="`time-${index}-from`"
                                                            v-model="window.starts_at"
                                                            :label="__('From')"
                                                            short
                                                            :invalid="!!error('times')"
                                                            :test-id="`time-${index}-from`"
                                                        />
                                                    </FormField>
                                                    <FormField :label="__('Until')" :for="`time-${index}-until`">
                                                        <TimeField
                                                            :id="`time-${index}-until`"
                                                            v-model="window.ends_at"
                                                            :label="__('Until')"
                                                            until
                                                            short
                                                            :invalid="!!error('times')"
                                                            :test-id="`time-${index}-until`"
                                                        />
                                                    </FormField>
                                                    <button v-if="form.times.length > 1" type="button" class="page-btn page-btn--danger page-btn--sm" :data-test="`time-${index}-remove`" @click="removeTime(index)">
                                                        {{ __('Remove') }}
                                                    </button>
                                                </div>
                                            </div>
                                        </FormField>
                                        <div v-if="form.times.length < MAX_TIMES">
                                            <button type="button" class="page-btn page-btn--sec page-btn--sm" data-test="add-time" @click="addTime">
                                                <IconPlus :size="14" aria-hidden="true" />{{ __('Add Time') }}
                                            </button>
                                        </div>
                                    </template>
                                    <label class="chk self-start">
                                        <input v-model="form.not_on_public_holidays" type="checkbox" data-test="not-on-public-holidays" />{{ __('Not on Public Holidays') }}
                                    </label>
                                </FormSection>
                            </template>

                            <FormSection v-if="stepped && step === LIMITS" :title="usesTitle">
                                <FormField v-if="minSpendShown" :label="__('Minimum Spend')" for="min_spend" optional :hint="__('Order subtotal before tax and service charge.')" :error="error('min_spend')">
                                    <AffixInput id="min_spend" v-model="form.min_spend_ringgit" prefix="RM" min="0" step="0.01" :placeholder="__('None')" :invalid="!!error('min_spend')" data-test="min-spend" />
                                </FormField>
                                <div class="fld-pair">
                                    <FormField :label="__('Uses per Member')" :tip="__('How many times one member can use it in the period.')" :error="error('uses_per_member')">
                                        <PresetNumber
                                            v-model="form.uses_per_member"
                                            :unit="__('uses')"
                                            :label="__('Uses per Member')"
                                            :invalid="!!error('uses_per_member')"
                                            test-id="uses-per-member"
                                        />
                                    </FormField>
                                    <FormField v-if="form.uses_per_member !== ''" :label="__('Period')" for="uses_period" :tip="__('Malaysian time; a week runs Monday to Sunday.')" :error="error('uses_period')">
                                        <Dropdown id="uses_period" v-model="form.uses_period" :options="usesPeriods" :aria-label="__('Period')" class="w-48" test-id="uses-period" />
                                    </FormField>
                                </div>
                            </FormSection>

                            <FormSection v-if="!stepped || step === LIMITS" :title="stepped ? __('Caps and Stacking') : __('Limits')">
                                <div class="fld-pair">
                                    <FormField
                                        :label="__('Total Cap')"
                                        for="cap_total"
                                        :tip="__('Most copies given out across all members, by every Campaign, Automation and Reward. At the cap, no more are given out.')"
                                        :hint="voucher && locked ? __(':count issued already', { count: formatNumber(voucher.counts.issued) }) : undefined"
                                        :error="error('cap_total')"
                                    >
                                        <input id="cap_total" v-model="form.cap_total" class="inp" type="number" min="1" step="1" :placeholder="__('No limit')" :aria-invalid="!!error('cap_total') || undefined" data-test="cap-total" />
                                    </FormField>
                                    <FormField :label="__('Daily Cap per Outlet')" for="daily_cap_per_outlet" :tip="__('Most uses at each outlet in a day, across all members.')" :error="error('daily_cap_per_outlet')">
                                        <input
                                            id="daily_cap_per_outlet"
                                            v-model="form.daily_cap_per_outlet"
                                            class="inp"
                                            type="number"
                                            min="1"
                                            step="1"
                                            :placeholder="__('No limit')"
                                            :aria-invalid="!!error('daily_cap_per_outlet') || undefined"
                                            data-test="daily-cap-per-outlet"
                                        />
                                    </FormField>
                                </div>
                                <FormField v-if="perMemberShown" :label="__('Copies per Member')" for="cap_per_member" :tip="__('Most copies one member can be given, by every Campaign, Automation and Reward.')" :error="error('cap_per_member')">
                                    <input id="cap_per_member" v-model="form.cap_per_member" class="inp w-40" type="number" min="1" step="1" :placeholder="__('No limit')" :aria-invalid="!!error('cap_per_member') || undefined" data-test="cap-per-member" />
                                </FormField>
                                <p v-if="stepped && limitsNotice === 'unbounded'" class="form-note form-note--warn" data-test="unbounded-notice">
                                    <IconAlertTriangle aria-hidden="true" />{{ __('Unlimited uses with no total cap puts no limit on the cost.') }}
                                </p>
                                <SwitchCard
                                    v-if="stepped && !cash"
                                    v-model="form.stackable"
                                    :title="__('Stackable')"
                                    :description="lines ? __('Can be used with other vouchers, and more than once, on the same order') : __('Can be used with other vouchers on the same order')"
                                    test-id="voucher-stackable"
                                />
                                <p v-if="stepped && limitsNotice === 'repeat-share'" class="form-note form-note--warn" data-test="repeat-share-notice">
                                    <IconAlertTriangle aria-hidden="true" />{{
                                        __('Stackable at :share% off its items: a large group order can use it again and again. Set a total cap or fewer uses per member.', {
                                            share: Math.round(dealShare(dealNumbers) ?? 0),
                                        })
                                    }}
                                </p>
                                <p v-else-if="stepped && limitsNotice === 'repeat-cap'" class="form-note form-note--warn" data-test="repeat-cap-notice">
                                    <IconAlertTriangle aria-hidden="true" />{{ __('Stackable with no total cap: a large group order can use it again and again.') }}
                                </p>
                            </FormSection>

                            <FormSection v-if="pausable && (!stepped || step === LIMITS)" :title="__('Availability')">
                                <SwitchCard
                                    v-model="form.paused"
                                    :title="__('Pause Voucher')"
                                    :description="
                                        direct
                                            ? __('It leaves members\' Wallets until you resume, and no one can use it meanwhile.')
                                            : __('Campaigns, Automations and Rewards give out no new copies until you resume. Members can still use the copies they hold.')
                                    "
                                    test-id="voucher-paused"
                                />
                            </FormSection>

                            <FormSection v-if="stepped && step === DISTRIBUTION" :title="__('Distribution')">
                                <div v-if="creating" class="ogrid" role="radiogroup" :aria-label="__('Distribution')">
                                    <label v-for="option in ways" :key="option.key" class="ochip" :class="{ on: way === option.key }" :data-test="`distribution-${option.key}`">
                                        <input v-if="option.why === null" v-model="form.distribution" type="radio" name="distribution" :value="option.key" class="sr-only" />
                                        <input v-else type="radio" name="distribution" :value="option.key" class="sr-only" disabled />
                                        <span class="ochip-top">
                                            <b><span class="ochip-ic" aria-hidden="true"><component :is="option.icon" :size="14" /></span>{{ option.title }}</b>
                                            <i class="ochip-rad" aria-hidden="true" />
                                        </span>
                                        <span>{{ option.text }}</span>
                                        <span v-if="option.why" class="ochip-why">{{ option.why }}</span>
                                    </label>
                                </div>
                                <!-- A created Voucher's way, read only: its Rewards change in Points-to-voucher. -->
                                <div v-else class="flex flex-col gap-2 text-[13px]" data-test="distribution-shown">
                                    <b>{{ distributionName(shownWay) }}</b>
                                    <ul v-if="rewards.length" class="flex flex-col gap-1">
                                        <li v-for="reward in rewards" :key="reward.id">
                                            <Link :href="`/rewards/${reward.id}`" class="lnk" :data-test="`distribution-reward-${reward.id}`">{{ reward.name }}</Link>
                                            {{ __(':points points', { points: formatNumber(reward.points) }) }}{{ reward.active ? '' : `, ${__('Off')}` }}
                                        </li>
                                    </ul>
                                    <p class="fld-hint">
                                        {{
                                            shownWay === 'wallet'
                                                ? __('Every eligible member has it in their Wallet while it is active.')
                                                : shownWay === 'promo_code'
                                                  ? __('Members enter its code in the Mobile App. Add codes for each place you share it from its page.')
                                                  : rewards.length
                                                  ? __('Change its price and limits in Points-to-voucher.')
                                                  : __('Give it out in a campaign, tier, referral or reward.')
                                        }}
                                    </p>
                                </div>
                                <p v-if="error('distribution')" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ error('distribution') }}</p>
                                <p v-if="creating && way === 'points' && pointsToVoucher === false" class="form-note" data-test="points-off-note">
                                    <IconInfoCircle aria-hidden="true" />{{ __('Points-to-voucher is off in Loyalty Rules: members see it once it is on.') }}
                                </p>
                            </FormSection>

                            <!-- Promo Code (v1.1 `codeForm`, ADR-050): a shared code or unique ones, and who can collect it. -->
                            <FormSection v-if="stepped && step === DISTRIBUTION && promoShown" :title="__('Promo Code')" data-test="promo-code">
                                <SegmentedSwitch v-model="form.promo_kind" :options="promoKinds" :aria-label="__('Promo Code')" class="self-start" data-test="promo-kind" />
                                <template v-if="!unique">
                                    <p class="fld-hint">{{ __('One code for everyone, for posters, social posts and SMS.') }}</p>
                                    <FormField :label="__('Code')" for="promo_code" :error="error('promo_code')">
                                        <!-- v1.1's `frow`: the code (w-m, 290px) and Suggest on one row, at every width. -->
                                        <div class="flex items-center gap-2">
                                            <input
                                                id="promo_code"
                                                v-model="form.promo_code"
                                                class="inp min-w-0 max-w-[290px] uppercase"
                                                maxlength="16"
                                                autocomplete="off"
                                                :aria-invalid="!!error('promo_code') || undefined"
                                                data-test="promo-code-input"
                                            />
                                            <button type="button" class="page-btn page-btn--sec page-btn--sm shrink-0" data-test="promo-suggest" @click="suggest">{{ __('Suggest') }}</button>
                                        </div>
                                    </FormField>
                                    <p v-if="caps.total === null" class="form-note form-note--warn" data-test="promo-no-cap">
                                        <IconAlertTriangle aria-hidden="true" />{{ __('A shared code can spread beyond your members. Set a total cap in Limits.') }}
                                    </p>
                                </template>
                                <template v-else>
                                    <p class="fld-hint">{{ __('Each code works once, for one member. For flyers, partners and influencers.') }}</p>
                                    <!-- v1.1's `frow`: How Many Codes and Suffix at w-xs (104px), Prefix up to w-m (290px); they wrap, so
                                         a phone stacks them. -->
                                    <div class="flex flex-wrap gap-3">
                                        <FormField :label="__('How Many Codes')" for="promo_count" :error="error('promo_count')" class="w-[104px]">
                                            <input
                                                id="promo_count"
                                                v-model="form.promo_count"
                                                class="inp"
                                                type="number"
                                                min="1"
                                                :max="MAX_CODES"
                                                step="1"
                                                :aria-invalid="!!error('promo_count') || undefined"
                                                data-test="promo-count"
                                            />
                                        </FormField>
                                        <FormField :label="__('Prefix')" for="promo_prefix" optional :error="error('promo_prefix')" class="w-[290px] max-w-full">
                                            <input id="promo_prefix" v-model="form.promo_prefix" class="inp uppercase" maxlength="6" placeholder="HH" autocomplete="off" data-test="promo-prefix" />
                                        </FormField>
                                        <FormField :label="__('Suffix')" for="promo_suffix" optional :error="error('promo_suffix')" class="w-[104px]">
                                            <input id="promo_suffix" v-model="form.promo_suffix" class="inp uppercase" maxlength="6" placeholder="MY" autocomplete="off" data-test="promo-suffix" />
                                        </FormField>
                                    </div>
                                    <p class="form-note form-note--plain" data-test="promo-examples">
                                        <IconTicket aria-hidden="true" /><span
                                            ><b>{{ __('Example codes:') }}</b> <code>{{ examples }}</code
                                            >. {{ __('Download the full list from the voucher page once saved.') }}</span
                                        >
                                    </p>
                                </template>
                                <FormField :label="__('Who Can Collect the Code')" :error="error('promo_who')">
                                    <SegmentedSwitch v-model="form.promo_who" :options="promoWhos" :aria-label="__('Who Can Collect the Code')" class="self-start" data-test="promo-who" />
                                    <p v-if="promoWhoHint" class="fld-hint" data-test="promo-who-hint">{{ promoWhoHint }}</p>
                                </FormField>
                                <div class="rule-card" data-test="promo-rules">
                                    <p class="rule-head"><IconInfoCircle aria-hidden="true" />{{ __('How Promo Codes Work') }}</p>
                                    <dl class="rule-list">
                                        <div v-for="[key, text] in promoRules" :key="key" class="rule-row">
                                            <dt>{{ key }}</dt>
                                            <dd>{{ text }}</dd>
                                        </div>
                                    </dl>
                                </div>
                            </FormSection>

                            <!-- Redeem with Points' fields (v1.1 step 5): the Reward Create Voucher puts on sale. -->
                            <FormSection v-if="stepped && step === DISTRIBUTION && creating && way === 'points'" :title="__('Points')">
                                <FormField :label="__('Points to Redeem')" for="points" :error="error('points')">
                                    <div class="w-44 max-w-full">
                                        <AffixInput id="points" v-model="form.points" :suffix="__('points')" min="1" step="1" :invalid="!!error('points')" data-test="points" />
                                    </div>
                                </FormField>
                                <FormField :label="__('Redemptions per Member')" :error="error('redemptions_per_member')">
                                    <PresetNumber
                                        v-model="form.redemptions_per_member"
                                        :presets="REDEMPTIONS"
                                        :unit="__('redemptions')"
                                        :label="__('Redemptions per Member')"
                                        :invalid="!!error('redemptions_per_member')"
                                        test-id="redemptions-per-member"
                                    />
                                </FormField>
                                <FormField :label="__('Last Day to Redeem')" for="redeem_until" optional :error="error('redeem_until')">
                                    <div class="w-44 max-w-full">
                                        <DateField
                                            id="redeem_until"
                                            :label="__('Last Day to Redeem')"
                                            v-model="form.redeem_until"
                                            :max="form.valid_until || undefined"
                                            class="w-full"
                                            :aria-invalid="!!error('redeem_until') || undefined"
                                            data-test="redeem-until"
                                        />
                                    </div>
                                </FormField>
                                <p class="fld-hint">{{ __('Spending points never lowers a member\'s tier.') }}</p>
                            </FormSection>

                            <div v-if="stepped && step === REVIEW" class="tsec-review" data-test="review">
                                <p v-if="reviewRows.every((row) => !row.miss)" class="vb-ok" data-test="review-ready">
                                    <IconCircleCheck :size="15" aria-hidden="true" /><span><b>{{ creating ? __('Ready to create.') : __('Ready to save.') }}</b> {{ __('Everything required is set.') }}</span>
                                </p>
                                <div class="review-box">
                                    <template v-for="row in reviewRows" :key="row.key">
                                        <button v-if="row.miss" type="button" class="review-row row-link" :data-test="`review-fix-${row.step + 1}`" @click="fix(row.step)">
                                            <span class="review-k">{{ row.key }}</span>
                                            <span class="review-miss"><IconAlertCircle :size="14" aria-hidden="true" />{{ __('Not set') }}</span>
                                            <span class="review-go">{{ __('Step :n', { n: row.step + 1 }) }}</span>
                                        </button>
                                        <div v-else class="review-row">
                                            <span class="review-k">{{ row.key }}</span>
                                            <span class="review-v">{{ row.value }}</span>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <div v-if="stepped" class="card-f">
                                <div class="card-f-l">
                                    <span class="card-step-meta" data-test="step-meta">{{ __('Step :n of :count', { n: step + 1, count: steps.length }) }}</span>
                                </div>
                                <div class="card-f-r">
                                    <button type="button" class="page-btn page-btn--sec page-btn--sm" :disabled="step === 0" data-test="back" @click="go(step - 1)">
                                        {{ __('Back') }}
                                    </button>
                                    <button v-if="step < REVIEW" type="submit" class="page-btn page-btn--sm" data-test="continue">{{ __('Continue') }}</button>
                                    <button v-else type="submit" class="page-btn page-btn--sm" :disabled="form.processing || !ready" data-test="save-voucher">
                                        {{ creating ? __('Create Voucher') : __('Save Changes') }}
                                    </button>
                                </div>
                            </div>
                        </form>
                    </Panel>
                </div>

                <aside class="bld-sum">
                    <WalletPreview :name="form.name" :benefit="offer" :terms="walletTerms(preview, validity)" :stage="stage" />

                    <template v-if="stepped">
                        <BuilderSummary
                            :terms="preview"
                            :offer="offer"
                            :name="form.name"
                            :validity="validity"
                            :caps="caps"
                            :current="step"
                            :dots="dots"
                            :eligibility-seen="visited.has(ELIGIBILITY)"
                            :who="whoCanUseShort(who)"
                            :outlet-total="outletTotal"
                            :limits-seen="visited.has(LIMITS)"
                            :distribution="way === null ? null : distributionName(way)"
                            :distribution-sub="distributionSub"
                            @go="go"
                        />
                        <EstimatedCost v-if="offer" :terms="preview" :cap-total="caps.total" :audience="costAudience" :item-names="names.items" />
                    </template>

                    <Panel v-else :title="__('Locked Rules')" :description="voucher?.distribution === 'wallet' ? __('Fixed once in Wallets') : __('Fixed once issued')" data-test="summary">
                        <dl class="bs-rows">
                            <div v-for="[key, value] in summary" :key="key">
                                <dt>{{ key }}</dt>
                                <dd :class="{ 'font-normal! text-(--ink3)': value === null }">{{ value ?? __('Not set') }}</dd>
                            </div>
                        </dl>
                    </Panel>
                </aside>
            </div>
        </div>
    </CdpLayout>
</template>
