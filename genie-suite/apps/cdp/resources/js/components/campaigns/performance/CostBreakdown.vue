<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { computed } from 'vue';
import TipLabel from '@/components/page/TipLabel.vue';
import { figureCell, textCell } from '@/exportCells';
import { __, formatMoney, formatShare } from '@/i18n';
import type { CampaignOverview } from '@/types/cdp';

/**
 * Cost Breakdown's body (CDP prototype v1.1 `campaign-performance.html` `cperf.cost`): Total Cost to the sen and its
 * share of Attributable Sales; one 12px bar in slate tones; then a row a cost with its swatch, amount and share,
 * Messaging naming its channels and the Automations'. Without the Mobile App there are no Vouchers, so no Discount
 * Given row; Bonus Points Given only when there are any. In the page's Excel export: Total Cost, then a row a cost.
 */
const props = defineProps<{
    performance: CampaignOverview;
    mobileApp: boolean;
}>();

const money = (sen: number): string => formatMoney(sen, 'MYR');

/** The prototype's slate tones (#3b3d4a, #98a0b8, #d0d4e2), on the theme's ink so dark mode keeps them apart. */
const TONES = ['color-mix(in srgb, var(--ink) 85%, var(--card-bg))', 'color-mix(in srgb, var(--ink) 45%, var(--card-bg))', 'color-mix(in srgb, var(--ink) 20%, var(--card-bg))'];

const now = computed(() => props.performance.now);
const share = (sen: number): string => (now.value.cost === 0 ? '' : formatShare(sen / now.value.cost));

const rows = computed(() => {
    const { discount, messaging, points } = now.value;
    const split = (
        [
            [__('WhatsApp'), props.performance.messaging.whatsapp],
            [__('SMS'), props.performance.messaging.sms],
            [__('Push Notification'), props.performance.messaging.push],
            [__('Automations'), props.performance.messaging.automations],
        ] as [string, number][]
    )
        .filter(([, sen]) => sen > 0)
        .map(([name, sen]) => `${name} ${money(sen)}`)
        .join(', ');

    return [
        props.mobileApp
            ? { key: 'discount', name: __('Discount Given'), tip: __("What members took off their orders with the campaigns' vouchers."), sub: '', sen: discount, color: TONES[0] }
            : null,
        { key: 'messaging', name: __('Messaging'), tip: __("What the channels billed for the campaigns' messages."), sub: split, sen: messaging, color: TONES[1] },
        points > 0
            ? { key: 'points', name: __('Bonus Points Given'), tip: __('Bonus points members earned from campaigns, at what they can take off an order with them.'), sub: '', sen: points, color: TONES[2] }
            : null,
    ].filter((row) => row !== null);
});

useExportSection(() => ({
    columns: ['', __('Cost'), __('Share'), ''],
    rows: [
        [
            textCell(__('Total Cost')),
            figureCell(money(now.value.cost)),
            figureCell(now.value.sales > 0 ? formatShare(now.value.cost / now.value.sales) : null),
            textCell(now.value.sales > 0 ? __('of Attributable Sales') : null),
        ],
        ...rows.value.map((row) => [textCell(row.name), figureCell(money(row.sen)), figureCell(share(row.sen)), textCell(row.sub)]),
    ],
}));

const barLabel = computed(() => rows.value.map((row) => `${row.name} ${share(row.sen)}`).join(', '));
</script>

<template>
    <div class="cost-break" data-test="cost-breakdown-body">
        <div class="cost-break-hero">
            <div>
                <span class="cost-break-label">
                    <TipLabel :tip="__('Messaging, voucher discounts, bonus points at their cash value, and any promotion spend.')">{{ __('Total Cost') }}</TipLabel>
                </span>
                <span class="cost-break-total tabular-nums" data-test="total-cost">{{ money(now.cost) }}</span>
            </div>
            <span v-if="now.sales > 0" class="cost-break-meta">
                <b class="tabular-nums">{{ formatShare(now.cost / now.sales) }}</b> {{ __('of Attributable Sales') }}
            </span>
        </div>
        <div v-if="now.cost > 0" class="dist-bar" role="img" :aria-label="barLabel">
            <template v-for="row in rows" :key="row.key">
                <i v-if="row.sen > 0" :style="{ width: `${(row.sen / now.cost) * 100}%`, background: row.color }" />
            </template>
        </div>
        <div class="cost-break-rows">
            <div v-for="row in rows" :key="row.key" class="cost-break-row" :data-test="`cost-${row.key}`">
                <div class="cost-break-name">
                    <i :style="{ background: row.color }" aria-hidden="true" />
                    <div>
                        <span class="cost-break-row-label"><TipLabel :tip="row.tip">{{ row.name }}</TipLabel></span>
                        <span v-if="row.sub" class="cost-break-sub tabular-nums">{{ row.sub }}</span>
                    </div>
                </div>
                <div class="cost-break-value">
                    <b class="tabular-nums">{{ money(row.sen) }}</b>
                    <span v-if="share(row.sen)" class="tabular-nums">{{ share(row.sen) }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
