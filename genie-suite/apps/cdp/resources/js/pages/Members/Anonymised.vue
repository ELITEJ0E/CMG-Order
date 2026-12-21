<script setup lang="ts">
import { IconUser } from '@tabler/icons-vue';
import MemberOrders from '@/components/member/MemberOrders.vue';
import { __, formatShortDate } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import type { MemberOrderPage, OrderNames } from '@/types/cdp';

/**
 * An anonymised Member (HITL 10b, ADR-043): their Member ID and every order, nothing else. Their personal data was
 * removed at their request; their orders and points still add up in every figure. Opened from All Members' Closed tab
 * or an order of theirs.
 */
const props = defineProps<{
    member: { id: string; code: string; joinedAt: string; anonymisedAt: string | null };
    /** All Members with the filters, sort and page it was left on (D4). */
    back: string;
    /** The business day (`Y-m-d`): a date in its year is written without the year. */
    asOf: string;
    /** Every order of theirs, voided ones included, newest first. */
    orders: MemberOrderPage;
    names: OrderNames;
}>();

const shortDate = (value: string): string => formatShortDate(value, props.asOf);
</script>

<template>
    <CdpLayout :title="__('Member')" :back-href="back" :trail="{ list: __('All Members'), href: '/members', kind: __('Member'), tile: 'grey', icon: IconUser, name: member.code }">
        <div class="page-head">
            <div class="min-w-0">
                <h1 class="tabular-nums" data-test="member-heading" data-record-name>{{ member.code }}</h1>
                <p data-test="member-summary">
                    {{
                        member.anonymisedAt
                            ? __('Anonymised :date, joined :joined', { date: shortDate(member.anonymisedAt), joined: shortDate(member.joinedAt) })
                            : __('Anonymised, joined :joined', { joined: shortDate(member.joinedAt) })
                    }}
                </p>
            </div>
            <span class="text-(length:--fs-sm) text-(--ink3)" data-test="anonymised-note">{{ __('Anonymised accounts can\'t be changed') }}</span>
        </div>

        <p class="chart-note" data-test="anonymised-why">
            {{ __('Their personal data was removed at their request. Only the Member ID is kept, with their orders and points, so figures still add up; if they sign up again, they get a new account.') }}
        </p>

        <MemberOrders :orders="orders" :names="names" :as-of="asOf" />
    </CdpLayout>
</template>
