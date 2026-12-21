<script setup lang="ts">
import { toast } from '@genie/ui/components/sonner';
import { Link, router } from '@inertiajs/vue3';
import { IconCheck, IconChevronRight, IconLock } from '@tabler/icons-vue';
import { computed } from 'vue';
import beelyMark from '@/../images/beely-mark.svg';
import beelyPleased from '@/../images/beely-pleased.svg';
import { __ } from '@/i18n';
import type { SetupStepRow } from '@/types/cdp';

/**
 * The Setup Guide's steps (CDP hi-fi `shell.js` `setupFrame`, `setupListHtml`), shared by the top bar's Setup popover
 * and the Setup Guide page: progress with Beely at its edge, then the steps by group. A row opens where the step is
 * done; its circle marks it done by hand, or unmarks one marked by hand; Skip all marks every step left. A step waiting
 * for the one before it is locked. With every step done, the list gives way to Beely's congratulations.
 */
const props = defineProps<{
    steps: SetupStepRow[];
    /** The page's own title, rather than "Setup Guide". */
    title?: string;
}>();

const hasVouchers = computed(() => props.steps.some((step) => step.key === 'voucher'));

const STEPS = computed<Record<SetupStepRow['key'], { title: string; description: string }>>(() => ({
    import: { title: __('Import your members'), description: __('Profiles, consent and opening points balances.') },
    loyalty: { title: __('Set the loyalty rules'), description: __('Earn rates, expiry and points-to-cash.') },
    tiers: { title: __('Set the tiers'), description: __('Each tier, when members reach it and how fast they earn.') },
    messaging: { title: __('Set messaging limits'), description: __('Weekly limit and quiet hours.') },
    referral: { title: __('Set up referrals'), description: __('What the referrer and the new member get.') },
    content: {
        title: __('Add banners and pop-ups'),
        // Without the Mobile App (no voucher step), the Mini Program's pop-up is all there is.
        description: hasVouchers.value ? __('What members see when they open the Mobile App.') : __('What members see when they open the Mini Program.'),
    },
    voucher: { title: __('Create your first voucher'), description: __('A welcome or birthday voucher is a good start.') },
    campaign: {
        title: __('Send your first campaign'),
        description: hasVouchers.value ? __('A message to a segment, with or without a voucher.') : __('A message to a segment.'),
    },
}));

const GROUPS = computed<Record<SetupStepRow['group'], string>>(() => ({
    foundation: __('Foundation'),
    channels: __('Channels and engagement'),
    launch: __('Launch'),
}));

const done = computed(() => props.steps.filter((step) => step.done).length);
const allDone = computed(() => props.steps.length > 0 && done.value === props.steps.length);
const percent = computed(() => Math.round((done.value / Math.max(props.steps.length, 1)) * 100));

const groups = computed(() => {
    const found: { key: SetupStepRow['group']; steps: SetupStepRow[] }[] = [];

    for (const step of props.steps) {
        const group = found.find((row) => row.key === step.group) ?? found[found.push({ key: step.group, steps: [] }) - 1];
        group.steps.push(step);
    }

    return found;
});

const VISIT = { preserveScroll: true, preserveState: true, only: ['setup'] };

function tick(step: SetupStepRow): void {
    if (step.locked) {
        toast(__('Create your first voucher to unlock this step'));

        return;
    }

    // A step the records show done stays done.
    if (step.done && !step.ticked) {
        return;
    }

    router.post(`/setup/${step.key}`, {}, VISIT);
}

function skipAll(): void {
    router.post('/setup/skip', {}, VISIT);
}
</script>

<template>
    <div v-if="!allDone" class="sp-head">
        <div class="sp-prog-wrap">
            <div class="sp-prog"><span :style="{ width: `${percent}%` }" /></div>
            <img class="sp-beely sp-beely--def" :src="beelyMark" alt="" :style="{ left: `${percent}%` }" />
            <img class="sp-beely sp-beely--hov" :src="beelyPleased" alt="" :style="{ left: `${percent}%` }" />
        </div>
        <div class="sp-head-top">
            <span class="sp-head-title">{{ title ?? __('Setup Guide') }}</span>
            <span class="sp-head-cnt" data-test="setup-count">{{ done }}/{{ steps.length }}</span>
        </div>
    </div>

    <div v-if="!allDone" class="sp-list" data-test="setup-steps">
        <template v-for="(group, index) in groups" :key="group.key">
            <div class="sp-grp-hd">
                <span>{{ GROUPS[group.key] }}</span>
                <button v-if="index === groups.length - 1" type="button" class="sp-skip" data-test="setup-skip" @click="skipAll">{{ __('Skip all') }}</button>
            </div>
            <div
                v-for="step in group.steps"
                :key="step.key"
                :class="['sp-item', step.locked ? 'sp-item--locked' : step.done ? 'sp-item--done' : 'sp-item--open']"
                :title="STEPS[step.key].description"
                :data-test="`setup-step-${step.key}`"
            >
                <button
                    type="button"
                    class="sp-state"
                    :aria-label="step.ticked ? __('Mark :step not done', { step: STEPS[step.key].title }) : __('Mark :step done', { step: STEPS[step.key].title })"
                    :aria-pressed="step.done"
                    :aria-disabled="step.locked || (step.done && !step.ticked)"
                    data-test="setup-tick"
                    @click="tick(step)"
                >
                    <IconLock v-if="step.locked" aria-hidden="true" />
                    <IconCheck v-else-if="step.done" aria-hidden="true" />
                </button>
                <span v-if="step.locked" class="sp-t">{{ STEPS[step.key].title }}</span>
                <Link v-else :href="step.href" class="sp-t sp-link">{{ STEPS[step.key].title }}</Link>
                <span class="sp-act" aria-hidden="true">
                    <template v-if="step.locked">{{ __('Unlock after voucher') }}</template>
                    <template v-else>{{ step.done ? __('Review') : __('Start') }} <IconChevronRight /></template>
                </span>
            </div>
        </template>
    </div>

    <div v-else class="sp-done" data-test="setup-done">
        <img class="sp-done-avatar" :src="beelyPleased" alt="" />
        <h4>{{ __("You've completed CDP setup!") }}</h4>
        <p>{{ __('All :count setup steps are done.', { count: steps.length }) }}</p>
    </div>
</template>
