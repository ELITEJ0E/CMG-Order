<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconArrowRight, IconX } from '@tabler/icons-vue';
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui';
import { computed, ref, watch } from 'vue';
import { __, formatDate, formatMoney, formatNumber, formatShare } from '@/i18n';
import { sendChannelLabel } from '@/messaging';
import { rememberedLink } from '@/periodScope';
import { COMPARE_COLORS, FIGURE_COLORS } from '@/trend';
import type { ReachChannel, ReachChannelRow, ReachDrawerData } from '@/types/cdp';

/**
 * All Members' Reachable drawer (CDP v1.1 `members.html` `reachPanel()`, gaps W6 MB-2), for everyone who sees All
 * Members: who can be messaged today and on which broadcast channels, each Member counted once; who cannot, and why,
 * each a link that filters the list; and how each broadcast channel's Campaign messages did over the default period.
 * Broadcast channels are SMS, WhatsApp, and push with the Mobile App, counted by consent: whether a number is on
 * WhatsApp is known only as a message goes out. Read when opened, so the counts are today's.
 */
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ show: [view: 'reachable' | 'none' | 'dnd'] }>();

const data = ref<ReachDrawerData | null>(null);
const failed = ref(false);

async function load(): Promise<void> {
    failed.value = false;

    try {
        const response = await fetch('/members/reachable/channels', {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(`Reach request failed: ${response.status}`);
        }

        data.value = (await response.json()) as ReachDrawerData;
    } catch {
        failed.value = true;
    }
}

watch(open, (opened) => {
    if (opened) {
        void load();
    }
});

const dash = '—';
const share = (count: number, of: number): string => (of > 0 ? formatShare(count / of) : dash);
const money = (sen: number): string => formatMoney(sen, 'MYR');

/**
 * Each combination's colour, the same wherever it shows: the design system's series, in v1.1's order of the
 * combinations (`members.html` `REACH.combos`: SMS + WhatsApp, all three, SMS + push, SMS only), then the rest.
 */
const COMBO_COLORS: Record<string, string> = {
    'sms+whatsapp': FIGURE_COLORS[0],
    'sms+whatsapp+push': FIGURE_COLORS[1],
    'sms+push': FIGURE_COLORS[2],
    sms: FIGURE_COLORS[3],
    whatsapp: FIGURE_COLORS[4],
    'whatsapp+push': COMPARE_COLORS[3],
    push: COMPARE_COLORS[4],
};

/** A combination's words: "SMS + WhatsApp", or "SMS only" for one channel. */
function comboLabel(channels: ReachChannel[]): string {
    const labels = channels.map(sendChannelLabel);

    return labels.length === 1 ? __(':channel only', { channel: labels[0] }) : labels.reduce((a, b) => __(':a + :b', { a, b }));
}

/** Each Member once, by the broadcast channels they can get: the bar's parts and the rows under it, largest first. */
const combos = computed(() =>
    (data.value?.combinations ?? [])
        .filter((combo) => combo.members > 0)
        .map((combo) => {
            const key = combo.channels.join('+');

            return { key, label: comboLabel(combo.channels), count: combo.members, color: COMBO_COLORS[key] };
        })
        .sort((a, b) => b.count - a.count),
);

const unreachable = computed(() => (data.value ? data.value.noConsent + data.value.doNotMarket + data.value.otherChannels : 0));

/** A channel's Campaign figures, or dashes when it sent nothing in the period or the warehouse was not read. */
function figures(row: ReachChannelRow): { messages: string; ordered: string; optOuts: string; perMessage: string; perOrder: string } {
    const sent = row.sent ?? 0;
    const free = row.channel === 'push';

    if (sent === 0 || row.messaged === undefined) {
        return { messages: dash, ordered: dash, optOuts: dash, perMessage: free ? __('Free') : dash, perOrder: dash };
    }

    const ordered = row.ordered ?? 0;
    const messaging = row.messaging ?? 0;

    return {
        messages: formatNumber(sent),
        ordered: row.rate === null || row.rate === undefined ? formatNumber(ordered) : `${formatNumber(ordered)} (${formatShare(row.rate)})`,
        optOuts: `${formatNumber(row.optOuts ?? 0)} (${share(row.optOuts ?? 0, row.messaged)})`,
        perMessage: free ? __('Free') : money(Math.round(messaging / sent)),
        perOrder: free ? __('Free') : ordered > 0 ? money(Math.round(messaging / ordered)) : dash,
    };
}

const periodText = computed(() => {
    const period = data.value?.performance.period;

    return period ? __('Campaign messages, :from – :to', { from: formatDate(period.start), to: formatDate(period.end) }) : '';
});

function show(view: 'reachable' | 'none' | 'dnd'): void {
    open.value = false;
    emit('show', view);
}
</script>

<template>
    <DialogRoot v-model:open="open">
        <DialogPortal>
            <DialogOverlay class="rec-scrim" />
            <DialogContent class="rec-sheet rch" data-test="reach-drawer">
                <header class="rch-h">
                    <div class="rch-ht">
                        <DialogTitle class="rch-title">{{ __('Reachable Members') }}</DialogTitle>
                        <DialogDescription class="rch-sub">{{ __('Who you can message, on which broadcast channels, and how each performs.') }}</DialogDescription>
                    </div>
                    <DialogClose class="rec-ibtn" :title="__('Close')" :aria-label="__('Close')" data-test="reach-close">
                        <IconX aria-hidden="true" />
                    </DialogClose>
                </header>

                <div class="rch-b">
                    <Link :href="rememberedLink('/members/reachable')" class="rch-trend" data-test="reach-trend">{{ __('Reachable members over time') }}<IconArrowRight aria-hidden="true" /></Link>

                    <p v-if="failed" class="rch-note" role="alert">
                        {{ __('The figures could not be read.') }}
                        <button type="button" class="lnk-btn" data-test="reach-retry" @click="load">{{ __('Try again') }}</button>
                    </p>
                    <p v-else-if="!data" class="rch-note" aria-live="polite">{{ __('Reading the figures…') }}</p>

                    <template v-if="data">
                        <section class="rch-sec" data-test="reach-can">
                            <h3>{{ __('Who you can reach') }}</h3>
                            <p class="rch-hs">
                                {{ __(':count members (:share), each counted once by the broadcast channels they can get', { count: formatNumber(data.reachable), share: share(data.reachable, data.members) }) }}
                            </p>
                            <div v-if="data.reachable > 0" class="rch-bar" aria-hidden="true">
                                <i v-for="row in combos" :key="row.key" :style="{ width: `${(row.count / data.reachable) * 100}%`, background: row.color }" :title="`${row.label}: ${formatNumber(row.count)}`" />
                            </div>
                            <div v-for="row in combos" :key="row.key" class="rch-row" :data-combo="row.key" :data-test="`reach-${row.key}`">
                                <i :style="{ background: row.color }" aria-hidden="true" />
                                <span>{{ row.label }}</span>
                                <span class="rch-n">{{ formatNumber(row.count) }}</span>
                                <span class="rch-pc">{{ share(row.count, data.reachable) }}</span>
                            </div>
                            <div class="rch-row rch-row--tot" data-test="reach-total">
                                <span />
                                <span>{{ __('Reachable') }}</span>
                                <span class="rch-n">{{ formatNumber(data.reachable) }}</span>
                                <span class="rch-pc">{{ data.reachable > 0 ? share(1, 1) : dash }}</span>
                            </div>
                        </section>

                        <section class="rch-sec" data-test="reach-cannot">
                            <h3>{{ __('Who you can\'t reach') }}</h3>
                            <p class="rch-hs">{{ __(':count members (:share), as at :date', { count: formatNumber(unreachable), share: share(unreachable, data.members), date: formatDate(data.today) }) }}</p>
                            <div class="rch-row" data-test="reach-none">
                                <span />
                                <span><button type="button" class="lnk-btn" data-test="reach-show-none" @click="show('none')">{{ __('No marketing consent') }}</button></span>
                                <span class="rch-n">{{ formatNumber(data.noConsent) }}</span>
                                <span class="rch-pc">{{ share(data.noConsent, data.members) }}</span>
                            </div>
                            <div class="rch-row" data-test="reach-dnd">
                                <span />
                                <span><button type="button" class="lnk-btn" data-test="reach-show-dnd" @click="show('dnd')">{{ __('Do Not Direct Market') }}</button></span>
                                <span class="rch-n">{{ formatNumber(data.doNotMarket) }}</span>
                                <span class="rch-pc">{{ share(data.doNotMarket, data.members) }}</span>
                            </div>
                            <div v-if="data.otherChannels > 0" class="rch-row" data-test="reach-other">
                                <span />
                                <span :title="data.push ? __('Consent to email only: Campaigns do not broadcast on it.') : __('Consent to email or push only: Campaigns do not broadcast on them.')">
                                    {{ __('Consent to other channels only') }}
                                </span>
                                <span class="rch-n">{{ formatNumber(data.otherChannels) }}</span>
                                <span class="rch-pc">{{ share(data.otherChannels, data.members) }}</span>
                            </div>
                        </section>

                        <section class="rch-sec" data-test="reach-performance">
                            <h3>{{ __('How each broadcast channel performs') }}</h3>
                            <p class="rch-hs">{{ data.performance.unavailable || !data.performance.period ? __('Campaign figures show after the first data build.') : periodText }}</p>
                            <div class="data-tbl-wrap">
                                <table class="data-tbl">
                                    <thead>
                                        <tr>
                                            <th scope="col">{{ __('Broadcast Channel') }}</th>
                                            <th scope="col" class="r">{{ __('Reachable') }}</th>
                                            <th scope="col" class="r">{{ __('Messages') }}</th>
                                            <th scope="col" class="r">{{ __('Ordered After') }}</th>
                                            <th scope="col" class="r">{{ __('Opt-Outs') }}</th>
                                            <th scope="col" class="r">{{ __('Cost / Message') }}</th>
                                            <th scope="col" class="r">{{ __('Cost / Order') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="row in data.performance.channels" :key="row.channel" :data-test="`reach-channel-${row.channel}`">
                                            <td>
                                                <b>{{ sendChannelLabel(row.channel) }}</b>
                                            </td>
                                            <td class="r tabular-nums">{{ formatNumber(row.reachable) }}</td>
                                            <td class="r tabular-nums">{{ figures(row).messages }}</td>
                                            <td class="r tabular-nums">{{ figures(row).ordered }}</td>
                                            <td class="r tabular-nums">{{ figures(row).optOuts }}</td>
                                            <td class="r tabular-nums">{{ figures(row).perMessage }}</td>
                                            <td class="r tabular-nums">{{ figures(row).perOrder }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <p class="rch-foot">
                                {{
                                    __(
                                        'Ordered After: members who ordered within 14 days of the message, with the share of those asked to order. A member sent a campaign on two broadcast channels counts once, on the channel that reached them first. Cost / Order: messaging cost for every member who ordered after. Push notifications are free.',
                                    )
                                }}
                            </p>
                        </section>
                    </template>
                </div>

                <footer class="rch-f">
                    <button type="button" class="page-btn page-btn--sm" data-test="reach-show-reachable" @click="show('reachable')">{{ __('Show Reachable Members') }}</button>
                </footer>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
