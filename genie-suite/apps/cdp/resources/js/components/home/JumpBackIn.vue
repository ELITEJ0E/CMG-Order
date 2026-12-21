<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Panel from '@/components/page/Panel.vue';
import { __, formatWhen } from '@/i18n';
import type { RecentRecord } from '@/types/cdp';
import RecordTile from './RecordTile.vue';

/**
 * Home's Jump Back In (CDP hi-fi `home.html`, as PostHog's and Notion Home's recently visited): the Campaigns,
 * Automations, Vouchers and Segments the person opened last, newest first, one line each: the type's tile, the record, when. The
 * type is the tile's colour and glyph, and its name sits in the row's title. No See All, as the prototype.
 */
defineProps<{ records: RecentRecord[] }>();

const TYPES: Record<RecentRecord['type'], string> = {
    campaign: __('Campaign'),
    automation: __('Automation'),
    voucher: __('Voucher'),
    segment: __('Segment'),
};
</script>

<template>
    <Panel :title="__('Jump Back In')" data-test="jump-back-in">
        <div v-if="records.length > 0" class="ev-rows">
            <Link
                v-for="record in records"
                :key="`${record.type}-${record.id}`"
                :href="record.href"
                class="ev-row ev-row--nw"
                :title="__(':type: :name', { type: TYPES[record.type], name: record.name })"
                data-test="recent-row"
            >
                <RecordTile :kind="record.type" />
                <span class="ev-name">
                    {{ record.name }}
                    <span v-if="record.draft" class="status-chip ms-1">{{ __('Draft') }}</span>
                </span>
                <span class="ev-until">{{ formatWhen(record.openedAt) }}</span>
            </Link>
        </div>
        <p v-else class="data-tbl-empty">{{ __('The Campaigns, Automations, Vouchers and Segments you open show here.') }}</p>
    </Panel>
</template>
