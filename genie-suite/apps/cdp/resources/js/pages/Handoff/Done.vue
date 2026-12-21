<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconChartPie, IconInfoCircle, IconTicket } from '@tabler/icons-vue';
import { computed, onMounted, ref } from 'vue';
import Panel from '@/components/page/Panel.vue';
import type { PageTrail } from '@/components/shell/pageTrail';
import type { HandoffFrom } from '@/handoff';
import { sendHandoff } from '@/handoff';
import { __ } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { rememberedLink } from '@/periodScope';

/**
 * The done card (CDP prototype v1.1 `builder-frame.js` `handoff.done`, W8): a Segment saved or a Voucher created in the
 * tab a Campaign or an Automation builder opened, in place of moving on to its page. It hands the record back to that
 * tab once, which picks it, and offers its page and Close Tab. A Voucher is live once created (ADR-041 §3), so the
 * Campaign or Automation can go out with it.
 */
const props = defineProps<{
    made: { kind: 'segment' | 'voucher'; id: number; name: string; from: HandoffFrom; tab: string };
}>();

const segment = computed(() => props.made.kind === 'segment');

const title = computed(() => (segment.value ? __('Segment :name Saved', { name: props.made.name }) : __('Voucher :name Created', { name: props.made.name })));
const picked = computed(() =>
    props.made.from === 'automation' ? __('It is picked in your automation. You can close this tab.') : __('It is picked in your campaign. You can close this tab.'),
);
const view = computed(() => (segment.value ? { href: rememberedLink(`/segments/${props.made.id}`), label: __('View Segment') } : { href: rememberedLink(`/vouchers/${props.made.id}`), label: __('View Voucher') }));
const trail = computed<PageTrail>(() =>
    segment.value
        ? { list: __('All Segments'), href: '/segments/library', kind: __('Segment'), tile: 'seg', icon: IconChartPie }
        : { list: __('All Vouchers'), href: '/vouchers', kind: __('Voucher'), tile: 'vch', icon: IconTicket },
);

/** The tab's note of what it has handed back, so going Back to this card does not send it again. */
const SENT = 'cdp.handoff.sent';

onMounted(() => {
    const key = `${props.made.kind}:${props.made.id}`;

    try {
        if (sessionStorage.getItem(SENT) === key) {
            return;
        }

        sessionStorage.setItem(SENT, key);
    } catch {
        // Without session storage, it is sent each time the card is drawn: the builder picks the same record again.
    }

    sendHandoff(props.made.tab, { kind: props.made.kind, id: props.made.id, name: props.made.name });
});

/** A browser may keep a tab open that a script did not open: then the card says to close it from the tab bar. */
const kept = ref(false);

function closeTab(): void {
    window.close();
    window.setTimeout(() => (kept.value = !window.closed), 200);
}
</script>

<template>
    <CdpLayout :title="segment ? __('New Segment') : __('New Voucher')" :trail="trail">
        <div class="max-w-140">
            <Panel panel-class="list-card form-card handoff-done" :title="title" :description="picked" data-test="handoff-done">
                <p v-if="kept" class="form-note form-note--in" role="status" data-test="handoff-kept">
                    <IconInfoCircle aria-hidden="true" />{{ __('Your browser kept this tab open. Close it from the tab bar.') }}
                </p>
                <div class="card-f">
                    <div class="card-f-l" />
                    <div class="card-f-r">
                        <Link :href="view.href" class="page-btn page-btn--sec page-btn--sm" data-test="handoff-view">{{ view.label }}</Link>
                        <button type="button" class="page-btn page-btn--sm" data-test="handoff-close" @click="closeTab">{{ __('Close Tab') }}</button>
                    </div>
                </div>
            </Panel>
        </div>
    </CdpLayout>
</template>
