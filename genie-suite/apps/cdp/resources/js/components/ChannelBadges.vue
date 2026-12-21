<script setup lang="ts">
import { Badge } from '@genie/ui/components/badge';
import { __ } from '@/i18n';
import { channelLabel } from '@/members';
import type { Channel } from '@/types/cdp';

defineProps<{ channels: Channel[] }>();
</script>

<template>
    <div class="flex flex-wrap gap-1">
        <Badge v-for="channel in channels" :key="channel" variant="secondary">{{ channelLabel(channel) }}</Badge>
        <span v-if="channels.length === 0" class="text-muted-foreground">{{ __('None') }}</span>
    </div>
</template>
