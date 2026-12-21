<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconAlertCircle } from '@tabler/icons-vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import type { FigureSplit, Funnel } from '@/campaignPage';
import { CHANNEL_ORDER, failureReasonLabel } from '@/campaignPage';
import FailureReasonsDialog from '@/components/campaigns/page/FailureReasonsDialog.vue';
import { __, formatMoney, formatMoneyWhole, formatNumber, formatShare } from '@/i18n';
import type { SendChannel } from '@/messaging';
import { sendChannelLabel } from '@/messaging';

/**
 * By Broadcast Channel (`campaign-page.js` `chanTable`): each Member counted once, on the channel that first reached
 * them, its name on a soft bar sized to its Attributable Sales, the rows by sales. Then its Members, Response Rate,
 * messaging cost and failed messages; the sales, share and rate columns wait for the first order. Push services report
 * no failures, so push's Failed is a dash. WhatsApp's row, when messages failed, opens a tray under it with why
 * (`failReasons`), ranked, and what each reason means; Escape closes it and gives the focus back to the row. A
 * Campaign's tray links to All Members narrowed to the Members it failed for (CP-27). A Campaign's Breakdown and an
 * Automation's (K8c) both show it.
 */
const props = defineProps<{
    split: FigureSplit | undefined;
    failures: Record<string, Record<string, number>> | undefined;
    /** A Campaign's View N Failed Members; an Automation's has none. */
    failedMembers?: { count: number; href: string } | null;
}>();

const NONE: Funnel = { messaged: 0, orderedAfter: 0, usedVoucher: 0, optedOut: 0, responseRate: null };
const dash = '—';

const rows = computed(() => {
    const split = props.split;
    const keys = Object.keys(split?.funnel ?? {}) as SendChannel[];
    const salesOf = (key: string): number => split?.sales[key] ?? 0;
    const total = keys.reduce((sum, key) => sum + salesOf(key), 0);
    const top = Math.max(1, ...keys.map(salesOf));

    return [...keys]
        .sort((a, b) => salesOf(b) - salesOf(a) || CHANNEL_ORDER.indexOf(a) - CHANNEL_ORDER.indexOf(b))
        .map((key) => {
            const funnel = split?.funnel[key] ?? NONE;
            const sales = salesOf(key);
            const failed = key === 'push' ? null : Object.values(props.failures?.[key] ?? {}).reduce((sum, count) => sum + count, 0);

            return {
                key,
                name: sendChannelLabel(key),
                bar: sales ? Math.max(2, (sales / top) * 100) : 0,
                sales: formatMoneyWhole(sales, 'MYR'),
                share: total > 0 ? formatShare(sales / total) : dash,
                messaged: formatNumber(funnel.messaged),
                rate: funnel.responseRate === null ? dash : formatShare(funnel.responseRate),
                cost: key === 'push' ? __('Free') : formatMoney(split?.cost[key] ?? 0, 'MYR'),
                failed,
                // WhatsApp's failures open a tray of why.
                opens: key === 'whatsapp' && (failed ?? 0) > 0,
                ordered: funnel.orderedAfter,
            };
        });
});

/** Attributable Sales, Share and Response Rate wait for the first order. */
const ordered = computed(() => rows.value.some((row) => row.ordered > 0));
const columns = computed(() => (ordered.value ? 7 : 4));

const reasons = computed(() => {
    const all = Object.entries(props.failures?.whatsapp ?? {}).sort(([, a], [, b]) => b - a);
    const total = all.reduce((sum, [, count]) => sum + count, 0);

    return all.map(([reason, count]) => ({ reason, label: failureReasonLabel(reason), count: formatNumber(count), share: total ? formatShare(count / total) : dash }));
});

const opened = ref(false);
const helping = ref(false);
const toggle = ref<HTMLElement | null>(null);

function flip(): void {
    opened.value = !opened.value;
}

/** Escape closes the opened row and gives the focus back to it. */
function onKey(event: KeyboardEvent): void {
    if (event.key !== 'Escape' || !opened.value || helping.value) {
        return;
    }

    opened.value = false;
    void nextTick(() => toggle.value?.focus({ preventScroll: true }));
}

onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));

const setToggle = (el: unknown): void => {
    toggle.value = (el as HTMLElement | null) ?? null;
};
</script>

<template>
    <p v-if="rows.length === 0" class="data-tbl-empty">{{ __('Figures by channel fill in after the first Closed Day.') }}</p>
    <div v-else class="data-tbl-wrap">
        <table class="data-tbl data-tbl--card data-tbl--wrap-head chx" data-test="by-channel">
            <thead>
                <tr>
                    <th>{{ __('Broadcast Channel') }}</th>
                    <th v-if="ordered" class="r">{{ __('Attributable Sales') }}</th>
                    <th v-if="ordered" class="r">{{ __('Share') }}</th>
                    <th class="r">{{ __('Members Messaged') }}</th>
                    <th v-if="ordered" class="r">{{ __('Response Rate') }}</th>
                    <th class="r">{{ __('Messaging Cost') }}</th>
                    <th class="r">{{ __('Failed') }}</th>
                </tr>
            </thead>
            <tbody>
                <template v-for="row in rows" :key="row.key">
                    <tr
                        v-if="row.opens"
                        :ref="setToggle"
                        class="chx-r"
                        tabindex="0"
                        role="button"
                        :aria-expanded="opened"
                        :aria-label="__(':count WhatsApp messages failed. Show why', { count: formatNumber(row.failed ?? 0) })"
                        :data-test="`channel-row-${row.key}`"
                        @click="flip"
                        @keydown.enter.prevent="flip"
                        @keydown.space.prevent="flip"
                    >
                        <td>
                            <span class="data-tbl-bln">
                                <span v-if="row.bar" class="data-tbl-bar" :style="{ width: `${row.bar.toFixed(1)}%` }" aria-hidden="true" />
                                <span class="data-tbl-nm">{{ row.name }}</span>
                            </span>
                        </td>
                        <td v-if="ordered" class="r tabular-nums">{{ row.sales }}</td>
                        <td v-if="ordered" class="r tabular-nums">{{ row.share }}</td>
                        <td class="r tabular-nums">{{ row.messaged }}</td>
                        <td v-if="ordered" class="r tabular-nums">{{ row.rate }}</td>
                        <td class="r tabular-nums">{{ row.cost }}</td>
                        <td class="r tabular-nums">
                            <span class="fx-flag"><IconAlertCircle aria-hidden="true" /><span>{{ formatNumber(row.failed ?? 0) }}</span></span>
                        </td>
                    </tr>
                    <tr v-else :data-test="`channel-row-${row.key}`">
                        <td>
                            <span class="data-tbl-bln">
                                <span v-if="row.bar" class="data-tbl-bar" :style="{ width: `${row.bar.toFixed(1)}%` }" aria-hidden="true" />
                                <span class="data-tbl-nm">{{ row.name }}</span>
                            </span>
                        </td>
                        <td v-if="ordered" class="r tabular-nums">{{ row.sales }}</td>
                        <td v-if="ordered" class="r tabular-nums">{{ row.share }}</td>
                        <td class="r tabular-nums">{{ row.messaged }}</td>
                        <td v-if="ordered" class="r tabular-nums">{{ row.rate }}</td>
                        <td class="r tabular-nums">{{ row.cost }}</td>
                        <td class="r tabular-nums">
                            <span v-if="row.failed === null" class="text-(--ink3)" :title="__('Push services do not report failures')" data-test="push-failed">{{ dash }}</span>
                            <template v-else>{{ formatNumber(row.failed) }}</template>
                        </td>
                    </tr>
                    <tr v-if="row.opens" v-show="opened" class="chx-x" data-test="failure-tray">
                        <td :colspan="columns">
                            <div class="chx-in">
                                <table class="data-tbl fx-t" data-test="failure-reasons">
                                    <thead>
                                        <tr>
                                            <th>{{ __('Why It Failed') }}</th>
                                            <th class="r">{{ __('Messages') }}</th>
                                            <th class="r">{{ __('Share') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="one in reasons" :key="one.reason">
                                            <td>{{ one.label }}</td>
                                            <td class="r tabular-nums">{{ one.count }}</td>
                                            <td class="r tabular-nums">{{ one.share }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                                <div class="fx-acts">
                                    <Link v-if="failedMembers" :href="failedMembers.href" class="page-btn page-btn--sec page-btn--sm" data-test="failed-members">
                                        {{ __('View :count Failed Members', { count: formatNumber(failedMembers.count) }) }}
                                    </Link>
                                    <button type="button" class="page-btn page-btn--ghost page-btn--sm" data-test="failure-help" @click="helping = true">{{ __('What Each Reason Means') }}</button>
                                </div>
                            </div>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
    <FailureReasonsDialog v-model:open="helping" :reasons="reasons.map((one) => one.reason)" />
</template>
