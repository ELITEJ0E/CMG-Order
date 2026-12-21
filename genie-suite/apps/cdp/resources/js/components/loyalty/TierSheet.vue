<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { IconStar, IconX } from '@tabler/icons-vue';
import { DialogClose, DialogContent, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui';
import { computed, reactive, ref, watch } from 'vue';
import AffixInput from '@/components/form/AffixInput.vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import { __, formatNumber } from '@/i18n';
import { pointsAmount } from '@/loyalty';
import type { RewardVoucher, TierMoves, TierPeriod } from '@/types/cdp';
import { useUnsaved } from '@/unsaved';

/**
 * A tier's editor (CDP hi-fi v1.0 `loyalty-settings.html` tier drawer, `edit-tier.html`, HITL 40), headed as v1.1's
 * `edit-tier.html` (HITL 76) by the tier's tile, its name and its place in the ladder: its name, where it
 * starts, what it earns, the Vouchers it gives (only with the Mobile App, whose Wallet they go in) and its perk, with
 * Who Would Move under them, worked out on the server from today's Members as the threshold changes. It edits a copy:
 * Apply puts it in the page's draft, which Save Changes saves; Remove Tier takes it out of the draft. Closing it over a
 * changed copy (Close, Cancel, Escape, the scrim) asks Leave Without Saving? first, as `edit-tier.html` does.
 */
export type TierDraft = {
    code: string;
    name: string;
    from_points: string;
    multiplier: string;
    /** A Voucher's ID, or '' for none. */
    reward_up: string;
    reward_birthday: string;
    reward_monthly: string;
    perk: string;
};

type Field = 'name' | 'from_points' | 'multiplier' | 'reward_up' | 'reward_birthday' | 'reward_monthly' | 'perk';

const props = defineProps<{
    /** The tier's place in the ladder: the ladder's length for a new one, which goes on top. */
    index: number;
    /** The ladder as the page's draft has it. */
    tiers: TierDraft[];
    vouchers: RewardVoucher[];
    mobileApp: boolean;
    maxPerk: number;
    tierPeriod: TierPeriod;
    pointsPerRinggit: string;
    /** The save's errors for this tier, by field. */
    serverErrors: Partial<Record<Field, string>>;
    /** The day a removed tier's Members move, as words. */
    removedMovesOn: string;
}>();

const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ apply: [tier: TierDraft]; remove: [] }>();

const isNew = computed(() => props.index >= props.tiers.length);
const entry = computed(() => props.index === 0);
const below = computed(() => props.tiers[props.index - 1] ?? null);
const above = computed(() => (isNew.value ? null : (props.tiers[props.index + 1] ?? null)));

const draft = reactive<TierDraft>(blank());
/** The copy as it opened, to tell whether it has changed since. */
const asOpened = ref('');
const unsaved = useUnsaved(() => open.value && JSON.stringify(draft) !== asOpened.value);
const tried = ref(false);
const removing = ref(false);

/** A new tier: above the top one, earning at least as much, as the prototype starts it. */
function blank(): TierDraft {
    const top = props.tiers[props.tiers.length - 1];

    return {
        code: '',
        name: '',
        from_points: String((Number(top?.from_points) || 0) + 1500),
        multiplier: String(Math.max(1.5, Number(top?.multiplier) || 1)),
        reward_up: '',
        reward_birthday: '',
        reward_monthly: '',
        perk: '',
    };
}

/** The prototype's checks, before the save's own: a name, a threshold between its neighbours', at least 0.5×. */
const problems = computed<Partial<Record<Field, string>>>(() => {
    const found: Partial<Record<Field, string>> = {};
    const from = Number(draft.from_points);
    const times = Number(draft.multiplier);

    if (!draft.name.trim()) {
        found.name = __('Enter a tier name.');
    } else if (props.tiers.some((tier, at) => at !== props.index && tier.name.trim().toLowerCase() === draft.name.trim().toLowerCase())) {
        found.name = __('Another tier has this name.');
    }

    if (!entry.value) {
        if (String(draft.from_points).trim() === '' || !(from > 0)) {
            found.from_points = __('Add the qualifying points a year.');
        } else if (below.value && from <= Number(below.value.from_points)) {
            found.from_points = __('Must exceed the previous tier (:points points).', { points: formatNumber(Number(below.value.from_points)) });
        } else if (above.value && from >= Number(above.value.from_points)) {
            found.from_points = __('Must be below the next tier (:points points).', { points: formatNumber(Number(above.value.from_points)) });
        }
    }

    if (!(times >= 0.5)) {
        found.multiplier = __('Enter at least 0.5x base.');
    } else if (below.value && times < Number(below.value.multiplier)) {
        found.multiplier = __('Earn at least as much as :tier (:times×).', { tier: below.value.name, times: pointsAmount(Number(below.value.multiplier)) });
    }

    if (draft.perk.trim().length > props.maxPerk) {
        found.perk = __('Keep the perk to :max characters.', { max: props.maxPerk });
    } else if (/[<>{}]/.test(draft.perk)) {
        found.perk = __('Use letters and words only.');
    }

    return found;
});

/** Once Apply is tried, the checks show as staff type; before it, the save's errors for the tier. */
function error(field: Field): string | undefined {
    return tried.value ? problems.value[field] : props.serverErrors[field];
}

const voucherOptions = computed(() => [{ value: '', label: __('None') }, ...props.vouchers.map((voucher) => ({ value: String(voucher.id), label: voucher.name }))]);

/** Why the chosen Voucher can't be given now, if it can't: it is tried again each day while its time lasts. */
function voucherNote(id: string): string | undefined {
    const problem = props.vouchers.find((voucher) => String(voucher.id) === id)?.problem;

    return problem ? __(':problem Members get it once it can be given.', { problem }) : undefined;
}

const rate = computed(() => {
    const points = Number(props.pointsPerRinggit) * Number(draft.multiplier);

    return Number.isFinite(points) && points > 0 ? __(':points points for each RM1.', { points: pointsAmount(points) }) : undefined;
});

// Who Would Move: the ladder with this tier as drafted, counted on the server from today's Members.
const preview = useHttp<{ tiers: { code: string | null; from_points: number }[]; tier_period: TierPeriod }, { tiers: TierMoves[] }>('post', '/loyalty/edit/tiers/preview', {
    tiers: [],
    tier_period: 'rolling_12',
});
const moves = ref<TierMoves | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;

function ladder(): { code: string | null; from_points: number }[] | null {
    const tiers = [...props.tiers];
    tiers[props.index] = draft;
    const thresholds = tiers.map((tier, at) => (at === 0 ? 0 : Number(tier.from_points)));

    // Only a ladder that climbs places Members: until then, nothing to count.
    return thresholds.every((points, at) => Number.isInteger(points) && (at === 0 || points > thresholds[at - 1]))
        ? tiers.map((tier, at) => ({ code: tier.code || null, from_points: thresholds[at] }))
        : null;
}

function refresh(wait = 300): void {
    clearTimeout(timer);
    timer = setTimeout(async () => {
        const tiers = open.value ? ladder() : null;

        if (tiers === null) {
            moves.value = null;

            return;
        }

        preview.cancel();
        preview.tiers = tiers;
        preview.tier_period = props.tierPeriod;
        const counted = await preview.submit().catch(() => null);
        moves.value = counted?.tiers[props.index] ?? null;
    }, wait);
}

watch(() => draft.from_points, () => refresh());

// Opening fills the draft from the tier (or a new one) and counts it at once. After the preview it uses, which an
// already open sheet (the cold link) calls as it is set up.
watch(
    open,
    (opened) => {
        if (opened) {
            Object.assign(draft, isNew.value ? blank() : { ...props.tiers[props.index] });
            asOpened.value = JSON.stringify(draft);
            tried.value = false;
            removing.value = false;
            refresh(0);
        }
    },
    { immediate: true },
);

/** Closing without Apply: it asks first when the copy has changed. */
async function openChange(next: boolean): Promise<void> {
    if (next || (await unsaved.confirm())) {
        open.value = next;
    }
}

function apply(): void {
    tried.value = true;

    if (Object.keys(problems.value).length > 0) {
        return;
    }

    emit('apply', { ...draft, name: draft.name.trim(), perk: draft.perk.trim(), from_points: entry.value ? '0' : String(draft.from_points) });
    open.value = false;
}

function remove(): void {
    emit('remove');
    open.value = false;
}

/** Its place in the ladder, as the tier page's header gives it (v1.1 `edit-tier.html`, HITL 76), or New. */
const place = computed(() => (isNew.value ? __('New') : __('Tier :position of :count', { position: props.index + 1, count: props.tiers.length })));

const title = computed(() => (isNew.value ? __('New Tier') : __('Edit :tier', { tier: props.tiers[props.index]?.name || __('Tier') })));
</script>

<template>
    <DialogRoot :open="open" @update:open="openChange">
        <DialogPortal>
            <DialogOverlay class="rec-scrim" />
            <DialogContent class="rec-sheet tier-sheet" :aria-describedby="undefined" data-test="tier-sheet">
                <form class="tier-sheet-form" novalidate @submit.prevent="apply">
                    <header class="tier-sheet-h">
                        <span class="id-tile id-tile--tier id-tile--lg" aria-hidden="true"><IconStar /></span>
                        <DialogTitle class="tier-sheet-title" data-test="tier-sheet-title">{{ title }}</DialogTitle>
                        <span class="status-chip status-chip--plain" data-test="tier-sheet-place">{{ place }}</span>
                        <DialogClose class="rec-ibtn" :title="__('Close')" :aria-label="__('Close')" data-test="tier-sheet-close">
                            <IconX aria-hidden="true" />
                        </DialogClose>
                    </header>

                    <div class="tier-sheet-b">
                        <FormField :label="__('Tier Name')" for="tier-name" :error="error('name')">
                            <input
                                id="tier-name"
                                v-model="draft.name"
                                class="inp"
                                maxlength="50"
                                autocomplete="off"
                                :placeholder="__('e.g. Gold')"
                                :aria-invalid="!!error('name') || undefined"
                                data-test="tier-sheet-name"
                            />
                        </FormField>

                        <FormField v-if="entry" :label="__('Qualifying Points a Year')">
                            <span class="tier-sheet-entry">{{ __('From the first order (entry tier)') }}</span>
                        </FormField>
                        <FormField v-else :label="__('Qualifying Points a Year')" for="tier-from" :error="error('from_points')">
                            <AffixInput
                                id="tier-from"
                                v-model="draft.from_points"
                                :suffix="__('pts')"
                                min="1"
                                step="1"
                                :invalid="!!error('from_points')"
                                data-test="tier-sheet-from"
                            />
                        </FormField>

                        <FormField :label="__('Earns (Times Base)')" for="tier-earns" :hint="rate" :error="error('multiplier')">
                            <AffixInput
                                id="tier-earns"
                                v-model="draft.multiplier"
                                suffix="×"
                                min="0.5"
                                step="0.25"
                                :invalid="!!error('multiplier')"
                                data-test="tier-sheet-earns"
                            />
                        </FormField>

                        <template v-if="mobileApp">
                            <FormField v-if="!entry" :label="__('Reward on Reaching This Tier')" :hint="voucherNote(draft.reward_up)" :error="error('reward_up')">
                                <Dropdown
                                    v-model="draft.reward_up"
                                    :options="voucherOptions"
                                    searchable
                                    :aria-label="__('Reward on Reaching This Tier')"
                                    :invalid="!!error('reward_up')"
                                    test-id="tier-sheet-up"
                                />
                            </FormField>
                            <FormField :label="__('Birthday Voucher')" :hint="voucherNote(draft.reward_birthday)" :error="error('reward_birthday')">
                                <Dropdown
                                    v-model="draft.reward_birthday"
                                    :options="voucherOptions"
                                    searchable
                                    :aria-label="__('Birthday Voucher')"
                                    :invalid="!!error('reward_birthday')"
                                    test-id="tier-sheet-birthday"
                                />
                            </FormField>
                            <FormField :label="__('Monthly Voucher, Sent on the 1st')" :hint="voucherNote(draft.reward_monthly)" :error="error('reward_monthly')">
                                <Dropdown
                                    v-model="draft.reward_monthly"
                                    :options="voucherOptions"
                                    searchable
                                    :aria-label="__('Monthly Voucher, Sent on the 1st')"
                                    :invalid="!!error('reward_monthly')"
                                    test-id="tier-sheet-monthly"
                                />
                            </FormField>
                        </template>

                        <FormField :label="mobileApp ? __('Perk Shown in the App') : __('Perk')" for="tier-perk" optional :error="error('perk')">
                            <input
                                id="tier-perk"
                                v-model="draft.perk"
                                class="inp"
                                :maxlength="maxPerk"
                                autocomplete="off"
                                :placeholder="__('e.g. Free upsize on drinks')"
                                :aria-invalid="!!error('perk') || undefined"
                                data-test="tier-sheet-perk"
                            />
                        </FormField>

                        <section class="tier-moves" :aria-busy="preview.processing" data-test="tier-moves">
                            <h3 class="tier-moves-k">{{ __('Who Would Move') }}</h3>
                            <div class="tier-moves-row">
                                <span>{{ __('Move Up') }}</span><b data-test="tier-moves-up">{{ moves ? formatNumber(moves.up) : '—' }}</b>
                            </div>
                            <div class="tier-moves-row">
                                <span>{{ __('Move Down at Next Review') }}</span><b data-test="tier-moves-down">{{ moves ? formatNumber(moves.down) : '—' }}</b>
                            </div>
                            <div class="tier-moves-row">
                                <span>{{ __('Stay') }}</span><b data-test="tier-moves-stay">{{ moves ? formatNumber(moves.stay) : '—' }}</b>
                            </div>
                            <div v-if="moves && moves.past > 0" class="tier-moves-row">
                                <span>{{ __('Move Past It to a Higher Tier') }}</span><b data-test="tier-moves-past">{{ formatNumber(moves.past) }}</b>
                            </div>
                            <p class="fld-hint">{{ __("Worked out from today's members: up on their next order, down at their next review.") }}</p>
                        </section>
                    </div>

                    <div class="card-f">
                        <template v-if="removing">
                            <p class="tier-sheet-confirm" role="status" data-test="tier-sheet-confirm">
                                <b>{{ __('Remove :tier?', { tier: tiers[index]?.name }) }}</b>
                                {{ __('Its members move to the tier their qualifying points give on :day.', { day: removedMovesOn }) }}
                            </p>
                            <div class="card-f-r">
                                <button type="button" class="page-btn page-btn--sec page-btn--sm" @click="removing = false">{{ __('Keep It') }}</button>
                                <button type="button" class="page-btn page-btn--danger page-btn--sm" data-test="tier-sheet-remove-confirm" @click="remove">{{ __('Remove Tier') }}</button>
                            </div>
                        </template>
                        <template v-else>
                            <div class="card-f-l">
                                <button v-if="!isNew && !entry" type="button" class="page-btn page-btn--danger page-btn--sm" data-test="tier-sheet-remove" @click="removing = true">
                                    {{ __('Remove Tier') }}
                                </button>
                            </div>
                            <div class="card-f-r">
                                <DialogClose class="page-btn page-btn--sec page-btn--sm" type="button">{{ __('Cancel') }}</DialogClose>
                                <button type="submit" class="page-btn page-btn--sm" :disabled="tried && Object.keys(problems).length > 0" data-test="tier-sheet-apply">{{ __('Apply') }}</button>
                            </div>
                        </template>
                    </div>
                </form>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
