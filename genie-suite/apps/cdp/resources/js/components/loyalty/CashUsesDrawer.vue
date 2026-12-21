<script setup lang="ts">
import { IconX } from '@tabler/icons-vue';
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui';
import { computed, ref, watch } from 'vue';
import RecordLink from '@/components/list/RecordLink.vue';
import RankTable from '@/components/page/RankTable.vue';
import type { RankRow } from '@/components/page/RankTable.vue';
import { __, formatDate, formatMoney, formatNumber, formatPercent } from '@/i18n';
import { channelsText, orderChannelLabel } from '@/loyalty';
import { periodSearch } from '@/periodScope';
import { openRecord } from '@/records';
import type { CashUse, CashUsesData } from '@/types/cdp';

/**
 * Points Used's Cash Uses drawer (CDP v1.1 gaps W10, LR-4; prototype v1.1 `points-used.html` `cashUses()`), from its
 * Points to cash row: the points Members took off their bills in the chosen dates, the discount they gave at the
 * programme's rate now, the uses and the rate; the points by Order Channel, and where Members cannot spend them so;
 * and the latest ten uses, each opening its Member for staff who see personal data. Read when opened.
 */
const props = defineProps<{
    /** The chosen dates, as the page's URL has them (`period.query`). */
    query: Record<string, string>;
}>();

const open = defineModel<boolean>('open', { required: true });

const data = ref<CashUsesData | null>(null);
const failed = ref(false);

async function load(): Promise<void> {
    failed.value = false;

    try {
        const response = await fetch(`/loyalty/performance/points-used/cash-uses${periodSearch(props.query)}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(`Cash Uses request failed: ${response.status}`);
        }

        data.value = (await response.json()) as CashUsesData;
    } catch {
        failed.value = true;
    }
}

watch(open, (opened) => {
    if (opened) {
        void load();
    }
});

const money = (sen: number): string => formatMoney(sen, 'MYR');

const range = computed(() => {
    const period = data.value?.period;

    return period ? __(':from – :to', { from: formatDate(period.start), to: formatDate(period.end) }) : __('the chosen dates');
});

const figures = computed(() => {
    const current = data.value;

    if (!current) {
        return [];
    }

    return [
        { key: 'discount', label: __('Discount Given'), value: money(current.cash.discount) },
        { key: 'points', label: __('Points Spent'), value: formatNumber(current.cash.points) },
        { key: 'uses', label: __('Uses'), value: formatNumber(current.cash.uses) },
        { key: 'conversion', label: __('Conversion'), value: __(':points points = :money', { points: formatNumber(current.redemption.points), money: money(current.redemption.unit) }) },
    ];
});

const channels = computed<RankRow[]>(() => {
    const rows = data.value?.cash.channels ?? [];
    const total = rows.reduce((sum, row) => sum + row.points, 0);
    const largest = Math.max(1, ...rows.map((row) => row.points));

    return rows.map((row) => ({
        key: row.key || 'none',
        name: row.key === '' ? __('Not on an Order') : orderChannelLabel(row.key),
        bar: row.points / largest,
        value: formatNumber(row.points),
        support: total === 0 ? '' : formatPercent(row.points / total),
        href: null,
    }));
});

/** The prototype's "Kiosk does not offer points-to-cash.", for the channels where Members cannot spend points so. */
const notOffered = computed(() => {
    const channels = data.value?.notOffered ?? [];

    if (channels.length === 0) {
        return null;
    }

    return channels.length === 1
        ? __(':channel does not offer points-to-cash.', { channel: channelsText(channels) })
        : __(':channels do not offer points-to-cash.', { channels: channelsText(channels) });
});

/** A Member as the prototype names them: their name, else their mobile number, else (without personal data) their Member ID. */
const memberOf = (use: CashUse): string => use.name ?? use.phone ?? use.code;

function openUse(use: CashUse, event: MouseEvent): void {
    if (use.href === null || (event.target as HTMLElement).closest('a, button') || window.getSelection()?.toString()) {
        return;
    }

    openRecord(use.href, { title: memberOf(use), opener: (event.currentTarget as HTMLElement).querySelector<HTMLElement>('a[href]') });
}
</script>

<template>
    <DialogRoot v-model:open="open">
        <DialogPortal>
            <DialogOverlay class="rec-scrim" />
            <DialogContent class="rec-sheet rch cu" data-test="cash-uses-drawer">
                <header class="rch-h">
                    <div class="rch-ht">
                        <DialogTitle class="rch-title">{{ __('Cash Uses') }}</DialogTitle>
                        <DialogDescription class="rch-sub">
                            {{ __('Points spent as money off an order, :range. It is a discount, not a cash wallet, and it never lowers a member\'s tier.', { range }) }}
                        </DialogDescription>
                    </div>
                    <DialogClose class="rec-ibtn" :title="__('Close')" :aria-label="__('Close')" data-test="cash-uses-close">
                        <IconX aria-hidden="true" />
                    </DialogClose>
                </header>

                <div class="rch-b">
                    <p v-if="failed" class="rch-note" role="alert">
                        {{ __('The figures could not be read.') }}
                        <button type="button" class="lnk-btn" data-test="cash-uses-retry" @click="load">{{ __('Try again') }}</button>
                    </p>
                    <p v-else-if="!data" class="rch-note" aria-live="polite">{{ __('Reading the figures…') }}</p>

                    <template v-if="data">
                        <div class="rch-figs" data-test="cash-uses-figures">
                            <div v-for="fig in figures" :key="fig.key" class="rch-fig" :data-test="`cash-uses-${fig.key}`">
                                <span>{{ fig.label }}</span>
                                <b class="tabular-nums">{{ fig.value }}</b>
                            </div>
                        </div>

                        <section class="rch-sec" data-test="cash-uses-channels">
                            <h3>{{ __('By Order Channel') }}</h3>
                            <RankTable v-if="channels.length > 0" class="cu-gap" :rows="channels" :heads="[__('Order Channel'), __('Points'), __('Share')]" />
                            <p v-else class="rch-hs">{{ __('No points were spent as cash in the chosen dates.') }}</p>
                            <p v-if="notOffered" class="rch-foot" data-test="cash-uses-not-offered">{{ notOffered }}</p>
                        </section>

                        <section class="rch-sec" data-test="cash-uses-recent">
                            <h3>{{ __('Recent Uses') }}</h3>
                            <div v-if="data.latest.length > 0" class="data-tbl-wrap cu-gap">
                                <table class="data-tbl">
                                    <thead>
                                        <tr>
                                            <th scope="col">{{ __('Member') }}</th>
                                            <th scope="col">{{ __('Date') }}</th>
                                            <th scope="col">{{ __('Order Channel') }}</th>
                                            <th scope="col" class="r">{{ __('Points') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="use in data.latest"
                                            :key="use.id"
                                            :class="{ 'data-tbl-opens': use.href }"
                                            :data-test="`cash-use-${use.id}`"
                                            @click="openUse(use, $event)"
                                        >
                                            <td>
                                                <b>
                                                    <RecordLink v-if="use.href" :href="use.href" :name="memberOf(use)">{{ memberOf(use) }}</RecordLink>
                                                    <template v-else>{{ memberOf(use) }}</template>
                                                </b>
                                            </td>
                                            <td>{{ formatDate(use.date) }}</td>
                                            <td>{{ use.channel === null ? __('Not on an Order') : orderChannelLabel(use.channel) }}</td>
                                            <td class="r tabular-nums">{{ formatNumber(use.points) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <p v-else class="rch-hs">{{ __('No points were spent as cash in the chosen dates.') }}</p>
                        </section>
                    </template>
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
