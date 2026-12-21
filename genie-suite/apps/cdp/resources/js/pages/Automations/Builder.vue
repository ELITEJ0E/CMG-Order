<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { IconRefresh } from '@tabler/icons-vue';
import { computed, onBeforeUnmount, onMounted, provide, reactive, ref } from 'vue';
import type { AutomationBuilderProps, AutomationContext, AutomationPlan, AutomationStepKey } from '@/automationBuilder';
import { AUTOMATION_BUILDER, AUTOMATION_STEPS, automationStepLabel, automationStepOf, automationStepQuestion, inDays, triggerDefaults } from '@/automationBuilder';
import { useBuilderSteps, useHandoffPicks, useLiveCheck, usePlanMessage, useVoucherPick } from '@/builder';
import { BUILDER_MESSAGE } from '@/campaignBuilder';
import FlowCard from '@/components/automations/builder/FlowCard.vue';
import ReviewStep from '@/components/automations/builder/ReviewStep.vue';
import TriggerStep from '@/components/automations/builder/TriggerStep.vue';
import WhoStep from '@/components/automations/builder/WhoStep.vue';
import MessageStep from '@/components/campaigns/builder/MessageStep.vue';
import OfferStep from '@/components/campaigns/builder/OfferStep.vue';
import PlanPreview from '@/components/campaigns/builder/PlanPreview.vue';
import CampaignTestDialog from '@/components/campaigns/CampaignTestDialog.vue';
import StepBar from '@/components/form/StepBar.vue';
import Panel from '@/components/page/Panel.vue';
import { __ } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import type { SendChannel } from '@/messaging';
import { useBrand } from '@/messaging';
import type { AutomationTrigger } from '@/types/cdp';
import { useUnsaved } from '@/unsaved';

/**
 * The builder's automation mode (CDP prototype v1.1 `campaign-builder.html` with `auto`, K8b): Trigger, Who, Offer,
 * Message and Review under the step bar, with the Flow beside them, or the message's preview on Message and Review.
 * Who, Offer and Message are the Campaign builder's, its figures a month of the trigger. New Automation picks a
 * trigger with none yet and turns it on; Edit opens one as it was saved, at Review with its trigger locked, and saves
 * its changes; Make It Automatic opens the Lapsed member Automation at Review with a Win Back Campaign's voucher and
 * message laid over it. Nothing is kept until then: Cancel and Leave Without Saving? only.
 */
const props = defineProps<AutomationBuilderProps>();
const brand = useBrand();

// A deep copy, so editing never changes the page's props; they are reactive proxies, which structuredClone refuses.
const plan = reactive<AutomationPlan>(JSON.parse(JSON.stringify(props.plan)));
const nameEdited = ref(props.editing !== null);
const steps = computed(() => AUTOMATION_STEPS);
const step = ref(props.editing || props.from ? steps.value.length - 1 : Math.min(Math.max(plan.step, 0), steps.value.length - 1));

const { template, blanks, mirror } = usePlanMessage(plan, props, brand);
// No voucher swaps in the message-only starter; a voucher swaps back to the trigger's template (CP-11).
const pickVoucher = useVoucherPick(plan, props, template, mirror, () => (plan.trigger === null ? undefined : triggerDefaults(plan.trigger, brand.value).template));

/** A trigger picked fills in what it calls for (`startTrigger`), as a goal fills a Campaign; a typed name stays. */
function startTrigger(trigger: AutomationTrigger): void {
    const defaults = triggerDefaults(trigger, brand.value);
    const starter = defaults.template ? props.templates.find((one) => one.metaName === defaults.template && one.sendable) : undefined;

    Object.assign(plan, {
        trigger,
        timing: defaults.choice.timing,
        timing_value: defaults.choice.value,
        send_set: false,
        send_at: null,
        voucher_id: null,
        whatsapp_template_id: starter?.id ?? null,
        channels: props.channelOrder.filter((channel) => defaults.channels.includes(channel) && (channel !== 'push' || props.push.available)),
        sms_body: null,
        sms_own: false,
        push_title: null,
        push_body: null,
        push_own: false,
    });

    if (!nameEdited.value) {
        plan.name = defaults.name;
    }

    mirror();

    // With nothing for the push to mirror, it says the trigger's own words.
    const mirrored = (plan.channels.includes('whatsapp') && template.value !== null) || plan.channels.includes('sms');

    if (plan.channels.includes('push') && !mirrored && defaults.push) {
        plan.push_body = defaults.push;
    }
}

// A new one from `?trigger=` or Make It Automatic comes with its trigger only.
if (!props.editing && plan.trigger !== null && plan.timing === null) {
    startTrigger(plan.trigger);
}

const planJson = computed(() => JSON.stringify(plan));

/** What staff began with: Make It Automatic's carried message is a change of theirs to keep or leave. */
const snapshot = ref(planJson.value);

// Make It Automatic (`?copy=CODE&auto=1`): the Campaign's voucher and message over the Automation's.
if (props.from) {
    Object.assign(plan, props.from.message);
    mirror();
}

// ---- Reach and Cost for a month of the trigger, and what the plan still needs (AutomationPlanCheck).

const { reach, reachState, problems, refresh, settle } = useLiveCheck('/automations/reach', () => ({ ...plan, automation: props.editing?.id ?? null }));

const { stepKey, last, error, problems: allProblems, stepStates, go, next, refused } = useBuilderSteps<AutomationStepKey>({
    steps,
    step,
    stepOf: automationStepOf,
    label: automationStepLabel,
    problems,
    refresh,
    touched: props.editing || props.from ? steps.value : steps.value.slice(0, step.value),
    started: () => plan.trigger !== null,
});

// ---- Turn on, or save changes.

const dirty = computed(() => planJson.value !== snapshot.value);
const busy = ref(false);
const testing = ref(false);
useUnsaved(() => dirty.value && !busy.value);
const blocked = computed(() => Object.keys(problems.value).length > 0);

/** What saving keeps (`autoSnap`), to tell whether an edit changes anything: what it sends, to whom and when. */
function kept(one: AutomationPlan): string {
    const sends = (channel: SendChannel): boolean => one.channels.includes(channel);

    return JSON.stringify([
        one.name.trim(),
        one.timing,
        one.timing_value,
        one.send_set && inDays(one.timing) ? one.send_at : null,
        one.outlets === null ? null : [...one.outlets].sort(),
        one.voucher_id,
        props.channelOrder.filter(sends),
        sends('whatsapp') ? one.whatsapp_template_id : null,
        sends('sms') ? one.sms_body : null,
        sends('sms') && one.voucher_id !== null ? one.no_app_body : null,
        sends('push') ? [one.push_title, one.push_body] : null,
        blanks.value.map((key) => one.fills[key] ?? null),
    ]);
}

const unchanged = computed(() => props.editing !== null && kept(plan) === kept(props.editing.plan));
const whyOff = computed(() => {
    if (blocked.value) {
        return props.editing ? __('Fill in what is still needed above to save.') : __('Fill in what is still needed above to turn it on.');
    }

    return unchanged.value ? __('Change something to save.') : null;
});

async function save(): Promise<void> {
    busy.value = true;
    // No Reach and Cost check running over the save, so its toast reaches the page it opens.
    await settle();
    const data = { ...plan, step: step.value };
    const options = {
        preserveScroll: true,
        onSuccess: () => (snapshot.value = planJson.value),
        onError: (errors: Record<string, string>) => refused(errors),
        onFinish: () => (busy.value = false),
    };

    if (props.editing) {
        router.put(`/automations/${props.editing.id}`, data, options);
    } else {
        router.post('/automations', data, options);
    }
}

// ---- New Voucher opens the Voucher builder in a new tab, which hands the Voucher back to be picked here (W8);
// templates made in another tab are in the list when staff come back.

const { vouchers, handoff } = useHandoffPicks('automation', props, { voucher: (id) => pickVoucher(id) });

function reread(): void {
    router.reload({ only: ['vouchers', 'templates'] });
}

onMounted(() => window.addEventListener('focus', reread));
onBeforeUnmount(() => window.removeEventListener('focus', reread));

// ---- The side: the Flow, or the message's preview on Message and Review.

const tab = ref<SendChannel | null>(plan.channels[0] ?? null);
const previewChannels = computed(() =>
    stepKey.value === 'message' && tab.value ? [tab.value] : props.channelOrder.filter((channel) => plan.channels.includes(channel)),
);
const preview = computed(() => (stepKey.value === 'message' || stepKey.value === 'review') && plan.channels.length > 0);

const context: AutomationContext = {
    plan,
    page: props,
    brand,
    steps,
    stepKey,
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
    startTrigger,
    audienceMissing: computed(() => (plan.trigger === null ? __('Choose a trigger first') : null)),
    monthly: true,
    vouchers,
    handoff,
};

provide(AUTOMATION_BUILDER, context);
provide(BUILDER_MESSAGE, context);

const title = computed(() => (props.editing ? __('Edit Automation') : __('New Automation')));
const backHref = computed(() => (props.editing ? `/automations/${props.editing.id}` : '/automations'));
</script>

<template>
    <CdpLayout :title="title" :back-href="backHref" :trail="{ list: __('All Automations'), href: '/automations', kind: __('Automation'), tile: 'auto', icon: IconRefresh }">
        <StepBar :steps="stepStates" :current="step" @go="go">
            <Link :href="backHref" class="page-btn page-btn--sec page-btn--sm" data-test="cancel">{{ __('Cancel') }}</Link>
        </StepBar>

        <div class="@container">
            <div class="bld">
                <div class="bld-work">
                    <Panel panel-class="list-card form-card" :title="automationStepQuestion(stepKey)" :data-step="step + 1">
                        <form data-test="builder-step" novalidate @submit.prevent="last ? save() : next()">
                            <TriggerStep v-if="stepKey === 'trigger'" />
                            <WhoStep v-else-if="stepKey === 'who'" />
                            <OfferStep v-else-if="stepKey === 'offer'" kind="automation" />
                            <MessageStep v-else-if="stepKey === 'message'" @tab="(channel) => (tab = channel)" />
                            <ReviewStep v-else />

                            <div class="card-f">
                                <div class="card-f-l">
                                    <span class="card-step-meta" data-test="step-meta">{{ __('Step :n of :count', { n: step + 1, count: steps.length }) }}</span>
                                </div>
                                <div class="card-f-r">
                                    <button v-if="step > 0" type="button" class="page-btn page-btn--sec page-btn--sm" data-test="back" @click="go(step - 1)">{{ __('Back') }}</button>
                                    <button
                                        v-if="last"
                                        type="button"
                                        class="page-btn page-btn--sec page-btn--sm"
                                        :disabled="plan.channels.length === 0"
                                        data-test="send-test"
                                        @click="testing = true"
                                    >
                                        {{ __('Send Test') }}
                                    </button>
                                    <span v-if="last && whyOff" id="why-off" class="why-off" data-test="why-off">{{ whyOff }}</span>
                                    <button
                                        v-if="last"
                                        type="submit"
                                        class="page-btn page-btn--sm"
                                        :disabled="busy || whyOff !== null"
                                        :aria-describedby="whyOff ? 'why-off' : undefined"
                                        data-test="launch"
                                    >
                                        {{ editing ? __('Save Changes') : __('Turn On Automation') }}
                                    </button>
                                    <button v-else type="submit" class="page-btn page-btn--sm" data-test="continue">{{ __('Continue') }}</button>
                                </div>
                            </div>
                        </form>
                    </Panel>
                </div>

                <aside class="bld-sum">
                    <PlanPreview v-if="preview" :channels="previewChannels" />
                    <FlowCard v-else />
                </aside>
            </div>
        </div>

        <CampaignTestDialog v-model:open="testing" :plan="plan" :test-phones="testPhones" :channel-order="channelOrder" />
    </CdpLayout>
</template>
