<script setup lang="ts">
import { IconCalendarEvent, IconChartPie, IconRefresh, IconSpeakerphone, IconTicket } from '@tabler/icons-vue';

/**
 * A record's identity tile on Home and the Calendar (the prototype's `idTile`), as the shortcuts': Campaigns violet,
 * Automations cyan with v1.1's loop (`sync`), Vouchers teal, Segments magenta, public holidays rose.
 */
defineProps<{ kind: 'campaign' | 'automation' | 'voucher' | 'segment' | 'holiday' }>();

const TILES = {
    campaign: { tile: 'camp', icon: IconSpeakerphone },
    automation: { tile: 'auto', icon: IconRefresh },
    voucher: { tile: 'vch', icon: IconTicket },
    segment: { tile: 'seg', icon: IconChartPie },
    holiday: { tile: 'hol', icon: IconCalendarEvent },
} as const;
</script>

<template>
    <span :class="['id-tile', 'id-tile--lg', `id-tile--${TILES[kind].tile}`]" aria-hidden="true"><component :is="TILES[kind].icon" /></span>
</template>
