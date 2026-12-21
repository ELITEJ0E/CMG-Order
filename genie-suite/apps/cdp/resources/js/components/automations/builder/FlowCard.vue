<script setup lang="ts">
import { inject } from 'vue';
import { AUTOMATION_BUILDER } from '@/automationBuilder';
import AutomationFlow from '@/components/automations/builder/AutomationFlow.vue';
import { __, formatMoney, formatNumber } from '@/i18n';

/**
 * The side on Trigger, Who and Offer (`flowCard`): the Flow, then Each Month, the Members it will message in a month
 * of its trigger and what messaging them costs; a dash until a channel is chosen.
 */
const { plan, reach, reachState } = inject(AUTOMATION_BUILDER)!;
</script>

<template>
    <section class="card lf" data-test="flow-card" :aria-busy="reachState === 'loading'">
        <div class="lf-hd">
            <div><h3>{{ __('Flow') }}</h3></div>
        </div>
        <AutomationFlow />
        <div class="fl-mo" data-test="each-month">
            <span class="fl-mo-h">{{ __('Each Month') }}</span>
            <p v-if="reachState === 'error'" class="form-note form-note--warn m-0" role="status">{{ __('The Member facts could not be read just now. Try again in a moment.') }}</p>
            <div v-else class="lf-hero">
                <div class="lf-t">
                    <span>{{ __('Will Be Messaged') }}</span>
                    <b class="tabular-nums" data-test="month-will">{{ reach && plan.channels.length ? formatNumber(reach.will) : '—' }}</b>
                </div>
                <div class="lf-t">
                    <span>{{ __('Messaging Cost') }}</span>
                    <b class="tabular-nums" data-test="month-cost">{{ reach && plan.channels.length ? formatMoney(reach.cost, 'MYR') : '—' }}</b>
                    <small>{{ __('Excludes Discount Given') }}</small>
                </div>
            </div>
        </div>
    </section>
</template>
