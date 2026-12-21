<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { IconAlertCircle, IconCircleCheck, IconTicket } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import ConfirmAction from '@/components/campaigns/page/ConfirmAction.vue';
import Panel from '@/components/page/Panel.vue';
import RecordHead from '@/components/page/RecordHead.vue';
import WalletPreview from '@/components/vouchers/WalletPreview.vue';
import { __, formatDateTime } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { rememberedLink } from '@/periodScope';
import type { SharedProps, VoucherDraftDetails, VoucherDraftState, VoucherTerms } from '@/types/cdp';
import { buildMissing, buildOffer, distributionText, REVIEW_STEP, reviewRows, SET_STEPS } from '@/voucherReview';
import type { VoucherBuild } from '@/voucherReview';
import { voucherStageLabel, voucherStageTone, voucherTypeLabel, walletTerms } from '@/vouchers';

/**
 * A Voucher's draft (CDP prototype v1.1 `voucher-draft.html`; ADR-041 §3): an unfinished save from the builder, never
 * issued, tested or offered. The header names it (or "Untitled draft") with its Draft pill, says when it was saved and
 * how many required rows are left, and offers Delete Draft (only for one nothing names) and Continue Editing, which
 * opens the builder on the first step still missing something. Set So Far is the builder's Review rows, read only: a
 * missing row reads "Not set" and opens its step. Beside them, the Wallet Preview as set so far and Draft Summary.
 */
const props = defineProps<{
    voucher: VoucherDraftDetails;
    draft: VoucherDraftState;
}>();

const page = usePage<SharedProps>();
const manages = computed(() => page.props.nav.vouchers);
const statusError = computed(() => (page.props.errors as Record<string, string | undefined>).status);
const back = computed(() => rememberedLink('/vouchers'));
const name = computed(() => props.voucher.name || __('Untitled draft'));

/**
 * The terms as saved, with When It Can Be Used as it was left when unfinished (times that overlap or end before they
 * start), Choose Outlets and Order Types with none ticked as none, and a Buy X Get Y left At a Discount with no
 * percent yet as the builder reads it (NaN, where null is Free).
 */
const terms = computed<VoucherTerms>(() => ({
    ...props.voucher.terms,
    ...(props.draft.when ? { days: props.draft.when.days, times: props.draft.when.times } : {}),
    ...(props.draft.choose_outlets ? { outlet_ids: [] } : {}),
    ...(props.draft.no_order_types ? { order_types: [] } : {}),
    ...(props.draft.get_kind === 'percent' && props.voucher.terms.get_percent === null ? { get_percent: Number.NaN } : {}),
}));

/** The draft as saved, as the builder reads it. */
const build = computed<VoucherBuild>(() => {
    const draftTerms = terms.value;

    return {
        name: props.voucher.name,
        terms: draftTerms,
        timed: !!props.draft.when || !!draftTerms.days?.length || !!draftTerms.times?.length,
        validity: props.voucher.validity,
        who: props.voucher.who,
        caps: props.voucher.caps,
        paused: false,
        distribution: props.draft.distribution,
        points: props.draft.points,
        redemptionsPerMember: props.draft.redemptions_per_member,
        redeemUntil: props.draft.redeem_until,
        promo: props.draft.promo,
    };
});

const rows = computed(() => reviewRows(build.value));
const missing = computed(() => rows.value.filter((row) => row.miss));
/** Steps set (v1.1): the five before Review that miss nothing; all six once none does. */
const done = computed(() => (missing.value.length === 0 ? SET_STEPS.length + 1 : SET_STEPS.filter((step) => Object.keys(buildMissing(build.value, step)).length === 0).length));
/** Continue Editing opens the first step still missing something, or Review. */
const first = computed(() => missing.value[0]?.step ?? REVIEW_STEP);
const stepHref = (step: number): string => `/vouchers/${props.voucher.id}/edit?step=${step}`;

const caption = computed(() => {
    const saved = __('Saved :when', { when: formatDateTime(props.voucher.savedAt) });
    const left = missing.value.length;

    return left === 0 ? saved : left === 1 ? __(':saved, 1 required field left', { saved }) : __(':saved, :count required fields left', { saved, count: left });
});

const offer = computed(() => buildOffer(build.value));
/** Draft Summary's rows (v1.1 `lfRow`): a null value reads Not set. */
const summary = computed<{ key: string; value: string | null; test?: string }[]>(() => [
    { key: __('Completed'), value: __(':done of :count steps', { done: done.value, count: SET_STEPS.length + 1 }), test: 'draft-completed' },
    { key: __('Issued'), value: __('0 members') },
    { key: __('Type'), value: offer.value ? voucherTypeLabel(props.voucher) : null },
    { key: __('Distribution'), value: distributionText(build.value), test: 'draft-distribution' },
]);

const wallet = computed(() => ({ name: props.voucher.name, benefit: offer.value, terms: walletTerms(terms.value, props.voucher.validity), stage: 'draft' as const }));

/** Delete Draft, after "Delete This Draft?". The server checks again, and says so if something named it meanwhile. */
const confirmingDelete = ref(false);
const deleting = ref(false);

function deleteDraft(): void {
    router.delete(`/vouchers/${props.voucher.id}/draft`, {
        onStart: () => (deleting.value = true),
        onFinish: () => {
            deleting.value = false;
            confirmingDelete.value = false;
        },
    });
}
</script>

<template>
    <!-- The top bar names the kind as v1.1's REC_KIND does for `voucher-draft.html`: Voucher Draft. -->
    <CdpLayout :title="__('Voucher Draft')" :back-href="back" :trail="{ list: __('All Vouchers'), href: back, kind: __('Voucher Draft'), tile: 'vch', icon: IconTicket, name }">
        <RecordHead :name="name" kind="vch" :icon="IconTicket" name-test="voucher-name">
            <template #chips>
                <span class="status-chip" :class="voucherStageTone('draft')" data-test="voucher-stage">{{ voucherStageLabel('draft') }}</span>
            </template>
            <template #caption>
                <p data-test="draft-caption">{{ caption }}</p>
            </template>
            <template v-if="manages" #actions>
                <button v-if="voucher.deletable" type="button" class="page-btn page-btn--danger" :disabled="deleting" data-test="delete-draft" @click="confirmingDelete = true">
                    {{ __('Delete Draft') }}
                </button>
                <Link :href="stepHref(first)" class="page-btn" data-test="continue-editing">{{ __('Continue Editing') }}</Link>
            </template>
        </RecordHead>

        <p v-if="statusError" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ statusError }}</p>

        <div class="vch-split" data-test="voucher-draft">
            <Panel :title="__('Set So Far')" data-test="set-so-far">
                <div class="flex flex-col gap-3">
                    <p v-if="missing.length === 0" class="vb-ok" data-test="draft-complete">
                        <IconCircleCheck :size="15" aria-hidden="true" />
                        <span><b>{{ __('All required steps complete.') }}</b> {{ __('Continue Editing to review and create this voucher.') }}</span>
                    </p>
                    <div class="review-box">
                        <template v-for="row in rows" :key="row.key">
                            <Link v-if="row.miss && manages" :href="stepHref(row.step)" class="review-row row-link" :data-test="`draft-fix-${row.step + 1}`">
                                <span class="review-k">{{ row.key }}</span>
                                <span class="review-miss"><IconAlertCircle :size="14" aria-hidden="true" />{{ __('Not set') }}</span>
                                <span class="review-go">{{ __('Step :n', { n: row.step + 1 }) }}</span>
                            </Link>
                            <div v-else class="review-row">
                                <span class="review-k">{{ row.key }}</span>
                                <span v-if="row.miss" class="review-miss"><IconAlertCircle :size="14" aria-hidden="true" />{{ __('Not set') }}</span>
                                <span v-else class="review-v">{{ row.value }}</span>
                            </div>
                        </template>
                    </div>
                </div>
            </Panel>

            <aside class="vch-side">
                <WalletPreview v-bind="wallet" />
                <!-- v1.1's `VM.lfCard` with `lfRow`s: the label, then the value at the row's end; Not set in grey. -->
                <section class="card lf" data-test="draft-summary">
                    <div class="lf-hd">
                        <div>
                            <h3>{{ __('Draft Summary') }}</h3>
                        </div>
                    </div>
                    <div class="lf-rows">
                        <div v-for="row in summary" :key="row.key" class="lf-r">
                            <span class="lf-k">{{ row.key }}</span>
                            <span class="lf-v" :class="{ na: row.value === null }" :data-test="row.test">{{ row.value ?? __('Not set') }}</span>
                        </div>
                    </div>
                </section>
            </aside>
        </div>

        <ConfirmAction
            v-if="voucher.deletable"
            v-model:open="confirmingDelete"
            :title="__('Delete This Draft?')"
            :description="__('This cannot be undone.')"
            :keep="__('Cancel')"
            :action="__('Delete Draft')"
            :busy="deleting"
            test-id="delete-draft"
            @confirm="deleteDraft"
        />
    </CdpLayout>
</template>
