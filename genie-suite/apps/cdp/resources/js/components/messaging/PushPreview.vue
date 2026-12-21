<script setup lang="ts">
import { IconBell } from '@tabler/icons-vue';
import { __ } from '@/i18n';
import type { PushShown } from '@/types/cdp';

/** A push as a phone's lock screen shows it (slice 9c, D14). */
defineProps<{ push: PushShown; brand?: string }>();
</script>

<template>
    <div class="flex max-w-sm gap-3 rounded-xl border bg-muted/50 p-3" data-test="push-preview">
        <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground">
            <IconBell class="size-4" />
        </div>
        <div class="min-w-0 flex-1">
            <p v-if="brand" class="text-xs text-muted-foreground">{{ brand }} · {{ __('now') }}</p>
            <p class="truncate text-sm font-semibold" data-test="push-preview-title">{{ push.title }}</p>
            <p class="line-clamp-3 text-sm whitespace-pre-line" data-test="push-preview-body">{{ push.body }}</p>
        </div>
    </div>
</template>
