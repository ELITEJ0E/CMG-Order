<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconAlertTriangle, IconCircleCheck, IconCircleX, IconInfoCircle } from '@tabler/icons-vue';
import type { ReadinessCheck } from '@/campaignBuilder';

/** Pre-Send Readiness on a record (`campaign-page.js` `pageScheduled`): a row a check, under the card's line saying how many passed. */
defineProps<{ checks: ReadinessCheck[] }>();

const ICONS = { pos: IconCircleCheck, warn: IconAlertTriangle, bad: IconCircleX, info: IconInfoCircle };
</script>

<template>
    <div class="psr psr--flat">
        <div v-for="check in checks" :key="check.key" class="psr-r" :class="`psr-${check.kind}`" :data-test="`check-${check.key}`">
            <span class="psr-i"><component :is="ICONS[check.kind]" :size="16" aria-hidden="true" /></span>
            <div class="psr-t">
                <span>
                    <b>{{ check.lead }}</b> {{ check.text }}
                    <Link v-if="check.link" :href="check.link.href" class="text-(--beely-blue)">{{ check.link.label }}</Link>
                </span>
            </div>
        </div>
    </div>
</template>
