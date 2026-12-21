<script setup lang="ts">
import { IconAlertTriangle, IconCircleCheck, IconCircleX, IconInfoCircle } from '@tabler/icons-vue';
import type { ReadinessCheck } from '@/campaignBuilder';
import { readinessSummary } from '@/campaignBuilder';
import { __ } from '@/i18n';

/**
 * Pre-Send Readiness on the builder's Review (`checks`), a Campaign's or an Automation's: a row a check under the line
 * saying how many passed, which the rows that are only to know do not count. A row with a tick box holds it in `tick`. A row's link
 * opens in a new tab, so the build stays (v1.1's builder links out that way).
 */
const props = defineProps<{ checks: ReadinessCheck[] }>();

const ICONS = { pos: IconCircleCheck, warn: IconAlertTriangle, bad: IconCircleX, info: IconInfoCircle };
const counted = () => props.checks.some((check) => check.counted);
</script>

<template>
    <div class="psr" data-test="readiness">
        <div class="psr-h">
            <b>{{ __('Pre-Send Readiness') }}</b>
            <span v-if="counted()">{{ readinessSummary(checks) }}</span>
        </div>
        <div v-for="check in checks" :key="check.key" class="psr-r" :class="`psr-${check.kind}`" :data-test="`check-${check.key}`">
            <span class="psr-i"><component :is="ICONS[check.kind]" :size="16" aria-hidden="true" /></span>
            <div class="psr-t">
                <span>
                    <b>{{ check.lead }}</b> {{ check.text }}
                    <a v-if="check.link" :href="check.link.href" target="_blank" rel="noopener" class="text-(--beely-blue)">{{ check.link.label }}</a>
                </span>
                <slot v-if="check.tick" name="tick" />
            </div>
        </div>
    </div>
</template>
