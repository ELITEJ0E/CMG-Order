<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { IconSpeakerphone } from '@tabler/icons-vue';
import { computed, onBeforeUnmount, onMounted, provide, reactive, ref } from 'vue';
import { useBuilderSteps, useHandoffPicks, useLiveCheck, usePlanMessage, useVoucherPick } from '@/builder';
import type { BuilderContext, BuilderProps, CampaignPlan, StepKey } from '@/campaignBuilder';
import { BUILDER, BUILDER_MESSAGE, defaultName, goalOf, isSelfPromote, mainLabel, stepLabel, stepOfField, stepQuestion, stepsFor } from '@/campaignBuilder';
import GoalStep from '@/components/campaigns/builder/GoalStep.vue';
import MessageStep from '@/components/campaigns/builder/MessageStep.vue';
import OfferStep from '@/components/campaigns/builder/OfferStep.vue';
import PlanPreview from '@/components/campaigns/builder/PlanPreview.vue';
import ReviewStep from '@/components/campaigns/builder/ReviewStep.vue';
import SideCards from '@/components/campaigns/builder/SideCards.vue';
import WhenStep from '@/components/campaigns/builder/WhenStep.vue';
import WhereStep from '@/components/campaigns/builder/WhereStep.vue';
import WhoStep from '@/components/campaigns/builder/WhoStep.vue';
import CampaignTestDialog from '@/components/campaigns/CampaignTestDialog.vue';
import StepBar from '@/components/form/StepBar.vue';
import Panel from '@/components/page/Panel.vue';
import { __ } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import type { SendChannel } from '@/messaging';
import { useBrand } from '@/messaging';
import { useUnsaved } from '@/unsaved';

/**
 * The Campaign builder (CDP prototype v1.1 `campaign-builder.html`, K5): one step at a time under the step bar, Goal,
 * Who, Offer, Message, When and Review (an announcement has no Offer; a self-promote Campaign has Goal, Offer, Where
 * and Review), with the Summary and Reach & Cost beside it, or the message's preview on Message and Review. The plan
 * lives here and the steps write to it; Reach and Cost, and what the plan still needs, come from the server as it
 * changes. Save as Draft keeps it under Drafts; the last step sends, schedules or starts it. Opened by Edit (K6c), it
 * has a launched Campaign's plan with every step done, and Save Changes in place of Save as Draft and the launch.
 */
const props = defineProps<BuilderProps>();
const brand = useBrand();

/** What Change goal hands back to the builder through the goal picker (`keepForGoal`). */
const KEEP = 'cdp.campaign-builder.keep';
type Kept = { plan: CampaignPlan; nameEdited: boolean; draftId: number | null };

// A deep copy, so editing never changes the page's props; they are reactive proxies, which structuredClone refuses.
const plan = reactive<CampaignPlan>(JSON.parse(JSON.stringify(props.plan)));
const nameEdited = ref(!props.fresh);
const keptDraft = ref<number | null>(null);
const kept = ref<string[]>([]);
const oneOff = ref(new URLSearchParams(window.location.search).has('oneoff'));
const draftId = computed(() => props.draft?.id ?? keptDraft.value);

const steps = computed(() => stepsFor(plan.goal));
const step = ref(Math.min(Math.max(plan.step, 0), steps.value.length - 1));

const { template, blanks, mirror } = usePlanMessage(plan, props, brand);
// No voucher swaps in the message-only starter; a voucher swaps back to the goal's template (CP-11).
const pickVoucher = useVoucherPick(plan, props, template, mirror, () => goalOf(plan.goal).defaults.template);

// ---- A fresh plan takes its goal's choices (`startGoal`): only what the Tenant has, a Prebuilt Segment by its key and
// a starter template by its Meta name; Change goal brings back what was there.

function startGoal(): void {
    const defaults = goalOf(plan.goal).defaults;
    const segment = defaults.segment ? props.segments.find((one) => one.prebuilt === defaults.segment) : undefined;
    const starter = defaults.template ? props.templates.find((one) => one.metaName === defaults.template && one.sendable) : undefined;

    plan.segment_id ??= segment?.id ?? null;
    plan.whatsapp_template_id ??= starter?.id ?? null;

    if (plan.channels.length === 0) {
        plan.channels = props.channelOrder.filter((channel) => (defaults.channels ?? []).includes(channel) && (channel !== 'push' || props.push.available));
    }

    plan.when ??= defaults.when ?? null;

    if (defaults.daypart && plan.details.dayparts.length === 0 && plan.details.hours_from === null) {
        plan.details.dayparts = [defaults.daypart];
        plan.details.days = plan.details.days.length ? plan.details.days : ['mon', 'tue', 'wed', 'thu', 'fri'];
    }

    if (!nameEdited.value) {
        plan.name = defaultName(plan.goal, plan.details);
    }

    if (isSelfPromote(plan.goal)) {
        plan.starts_on ??= props.today;
    }

    mirror();
}

/**
 * Change goal keeps what still applies (v1.1 `startGoal(k, prev)`, 23 Nov): a typed name, the chosen outlets, the
 * channels and their text, the timing and the occasion. The Segment, offer and message are set for the new goal.
 */
function keepFromChange(): void {
    let was: Kept | null = null;

    try {
        was = JSON.parse(sessionStorage.getItem(KEEP) ?? 'null') as Kept | null;
        sessionStorage.removeItem(KEEP);
    } catch {
        was = null;
    }

    if (was === null) {
        return;
    }

    const prev = was.plan;
    const goal = plan.goal;
    const promo = isSelfPromote(goal) || isSelfPromote(prev.goal);
    keptDraft.value = was.draftId;

    if (prev.goal === goal) {
        return;
    }

    if (was.nameEdited && prev.name.trim() !== '') {
        plan.name = prev.name;
        nameEdited.value = true;
        kept.value.push(__('name'));
    }

    if (goal !== 'one_outlet' && prev.outlets !== null && prev.outlets.length > 0) {
        plan.outlets = [...prev.outlets];
        kept.value.push(__('outlets'));
    }

    if (!promo && prev.channels.length > 0) {
        Object.assign(plan, {
            channels: [...prev.channels],
            sms_body: prev.sms_body,
            sms_own: prev.sms_own,
            no_app_body: prev.no_app_body,
            push_title: prev.push_title,
            push_body: prev.push_body,
            push_own: prev.push_own,
        });
        kept.value.push(__('channels and their text'));
    }

    if (!promo && prev.when !== null && goal !== 'quiet_time') {
        Object.assign(plan, { when: prev.when, send_on: prev.send_on, send_time: prev.send_time, repeat: prev.repeat, ends_on: prev.ends_on });
        kept.value.push(__('timing'));
    }

    if (prev.details.occasion) {
        plan.details.occasion = prev.details.occasion;
        kept.value.push(__('occasion'));
    }
}

/** Start fresh (`freshGoal`): the goal's own choices again, nothing kept. */
function freshGoal(): void {
    Object.assign(plan, JSON.parse(JSON.stringify(props.plan)), { step: plan.step });
    nameEdited.value = false;
    kept.value = [];
    startGoal();
}

if (props.fresh) {
    if (new URLSearchParams(window.location.search).has('keep')) {
        keepFromChange();
    }

    startGoal();
}

// ---- Reach and Cost, and what the plan still needs (PlanCheck), from the server as the plan changes; each step's
// errors once it has been left.

const { reach, reachState, problems, refresh, settle } = useLiveCheck('/campaigns/reach', () => ({ ...plan, campaign: draftId.value ?? props.editing?.id ?? null }));
const planJson = computed(() => JSON.stringify(plan));

const { stepKey, last, error, problems: allProblems, stepStates, go, next, refused } = useBuilderSteps<StepKey>({
    steps,
    step,
    stepOf: (field) => stepOfField(field, plan.goal),
    label: stepLabel,
    problems,
    refresh,
    // The steps before the one it opens on: none for a new plan, Goal for one from a Segment or a Voucher.
    touched: props.editing ? steps.value : steps.value.slice(0, step.value),
    started: () => plan.goal !== 'scratch',
});

// ---- Save, test, launch.

const snapshot = ref(planJson.value);
const dirty = computed(() => planJson.value !== snapshot.value);
const keeping = ref(false);
const busy = ref(false);
const testing = ref(false);
useUnsaved(() => dirty.value && !keeping.value && !busy.value);

/** The step bar's word on the work: untouched, changed since it opened or was saved, or the draft as saved. */
const saveState = computed<'dirty' | 'clean'>(() => (dirty.value ? 'dirty' : 'clean'));
const saveText = computed(() => (draftId.value === null ? __('Not saved yet') : dirty.value ? __('Unsaved changes') : __('Draft saved')));

async function saveDraft(): Promise<void> {
    busy.value = true;
    // No Reach and Cost check running over the save, so its toast reaches the page it opens.
    await settle();
    const data = { ...plan, step: step.value };
    const options = { preserveScroll: true, onSuccess: () => (snapshot.value = planJson.value), onFinish: () => (busy.value = false) };

    if (draftId.value !== null) {
        router.put(`/campaigns/${draftId.value}/draft`, data, options);
    } else {
        router.post('/campaigns/drafts', data, options);
    }
}

const blocked = computed(() => Object.keys(problems.value).length > 0);
const verb = computed(() => (props.editing ? __('save') : isSelfPromote(plan.goal) ? __('start it') : plan.when === 'now' || (plan.when === 'later' && plan.send_on === props.today) ? __('send') : __('schedule')));

async function launch(): Promise<void> {
    busy.value = true;
    await settle();
    const url = props.editing ? `/campaigns/${props.editing.id}/plan` : draftId.value !== null ? `/campaigns/${draftId.value}/launch` : '/campaigns/launch';
    router.visit(url, {
        method: props.editing ? 'put' : 'post',
        data: { ...plan, step: step.value },
        preserveScroll: true,
        onSuccess: () => (snapshot.value = planJson.value),
        onError: (errors) => refused(errors, ['campaign']),
        onFinish: () => (busy.value = false),
    });
}

/** Change goal (`keepForGoal`): back to the goal picker, which hands this plan back so nothing is lost. */
function changeGoal(): void {
    try {
        sessionStorage.setItem(KEEP, JSON.stringify({ plan, nameEdited: nameEdited.value, draftId: draftId.value } satisfies Kept));
    } catch {
        // Without session storage the new goal starts afresh.
    }

    keeping.value = true;
    router.visit(`/campaigns/create?change=1&goal=${plan.goal}`, { onCancel: () => (keeping.value = false) });
}

// ---- Build a segment and New Voucher open their builder in a new tab, which hands what it makes back to be picked
// here (W8); templates made in another tab are in the list when staff come back.

const { vouchers, segments, handoff } = useHandoffPicks('campaign', props, {
    segment: (id) => (plan.segment_id = id),
    // Once a send has given its voucher, a Campaign keeps it (D7), and has no New Voucher.
    voucher: props.editing?.offerFixed ? undefined : (id) => pickVoucher(id),
});

function reread(): void {
    router.reload({ only: ['segments', 'vouchers', 'templates'] });
}

onMounted(() => window.addEventListener('focus', reread));
onBeforeUnmount(() => window.removeEventListener('focus', reread));

// ---- The preview: the Message step's channel, or every channel on Review.

const tab = ref<SendChannel | null>(plan.channels[0] ?? null);
const previewChannels = computed(() =>
    stepKey.value === 'message' && tab.value ? [tab.value] : props.channelOrder.filter((channel) => plan.channels.includes(channel)),
);
const occasion = (key: string): string | null => (key === 'occasion' && plan.details.occasion ? __(plan.details.occasion) : null);
const side = computed(() => (stepKey.value === 'message' || stepKey.value === 'review') && plan.channels.length > 0 && !isSelfPromote(plan.goal));

const context: BuilderContext = {
    plan,
    page: props,
    brand,
    steps,
    template,
    blanks,
    reach,
    reachState,
    problems: allProblems,
    error,
    go,
    nameEdited,
    mirror,
    pickVoucher,
    audienceMissing: computed(() => (plan.segment_id === null ? __('Choose a segment first') : null)),
    monthly: false,
    vouchers,
    segments,
    handoff,
    kept,
    freshGoal,
    oneOff,
};

provide(BUILDER, context);
provide(BUILDER_MESSAGE, context);

const title = computed(() => (props.editing ? __('Edit Campaign') : draftId.value !== null ? __('Edit Draft Campaign') : __('New Campaign')));
// A new Campaign steps back to the goal picker (v1.1 "Back to Add Campaign"); an edit to its Campaign.
const backHref = computed(() => (props.editing ? `/campaigns/${props.editing.id}` : '/campaigns/create'));
</script>

<template>
    <CdpLayout :title="title" :back-href="backHref" :trail="{ list: __('All Campaigns'), href: '/campaigns', kind: __('Campaign'), tile: 'camp', icon: IconSpeakerphone }">
        <StepBar :steps="stepStates" :current="step" @go="go">
            <Link v-if="editing" :href="backHref" class="page-btn page-btn--sec page-btn--sm" data-test="cancel-edit">{{ __('Cancel') }}</Link>
            <template v-else>
                <span class="save-state" :data-state="saveState" data-test="save-state">{{ saveText }}</span>
                <button type="button" class="page-btn page-btn--sec page-btn--sm" :disabled="busy" data-test="save-draft" @click="saveDraft">{{ __('Save as Draft') }}</button>
            </template>
        </StepBar>

        <div class="@container">
            <div class="bld">
                <div class="bld-work">
                    <Panel panel-class="list-card form-card" :title="stepQuestion(stepKey)" :data-step="step + 1">
                        <form data-test="builder-step" novalidate @submit.prevent="last ? launch() : next()">
                            <GoalStep v-if="stepKey === 'goal'" @change-goal="changeGoal" />
                            <WhoStep v-else-if="stepKey === 'who'" />
                            <OfferStep v-else-if="stepKey === 'offer'" :kind="isSelfPromote(plan.goal) ? 'promo' : 'campaign'" :fixed="editing?.offerFixed === true" />
                            <MessageStep v-else-if="stepKey === 'message'" @tab="(channel) => (tab = channel)" />
                            <WhenStep v-else-if="stepKey === 'when'" />
                            <WhereStep v-else-if="stepKey === 'where'" />
                            <ReviewStep v-else />

                            <div class="card-f">
                                <div class="card-f-l">
                                    <span class="card-step-meta" data-test="step-meta">{{ __('Step :n of :count', { n: step + 1, count: steps.length }) }}</span>
                                </div>
                                <div class="card-f-r">
                                    <button v-if="step > 0" type="button" class="page-btn page-btn--sec page-btn--sm" data-test="back" @click="go(step - 1)">{{ __('Back') }}</button>
                                    <button
                                        v-if="last && !isSelfPromote(plan.goal)"
                                        type="button"
                                        class="page-btn page-btn--sec page-btn--sm"
                                        :disabled="plan.channels.length === 0"
                                        data-test="send-test"
                                        @click="testing = true"
                                    >
                                        {{ __('Send Test') }}
                                    </button>
                                    <span v-if="last && blocked" id="why-off" class="why-off" data-test="why-off">{{ __('Fill in what is still needed above to :verb.', { verb }) }}</span>
                                    <button
                                        v-if="last"
                                        type="submit"
                                        class="page-btn page-btn--sm"
                                        :disabled="busy || blocked"
                                        :aria-describedby="blocked ? 'why-off' : undefined"
                                        data-test="launch"
                                    >
                                        {{ editing ? __('Save Changes') : mainLabel(plan, today) }}
                                    </button>
                                    <button v-else type="submit" class="page-btn page-btn--sm" data-test="continue">{{ __('Continue') }}</button>
                                </div>
                            </div>
                        </form>
                    </Panel>
                </div>

                <aside class="bld-sum">
                    <PlanPreview v-if="side" :channels="previewChannels" :extra="occasion" />
                    <SideCards v-else />
                </aside>
            </div>
        </div>

        <CampaignTestDialog v-model:open="testing" :plan="plan" :test-phones="testPhones" :channel-order="channelOrder" />
    </CdpLayout>
</template>
