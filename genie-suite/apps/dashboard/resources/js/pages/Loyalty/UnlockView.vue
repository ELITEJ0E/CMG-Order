<script setup lang="ts">
import BeelyMark from '@/components/ask/BeelyMark.vue';
import { __ } from '@/i18n';

/**
 * Loyalty for a merchant without the CDP (hi-fi v1.2 `#unlock`, HITL 36): in
 * place of Members and Rewards, what Loyalty does, and Get Loyalty to the
 * plan's page. With no plan page yet (`planUrl` empty) the button is a link
 * that goes nowhere.
 */
defineProps<{
    planUrl: string | null;
}>();
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <section class="unlock" aria-labelledby="unlock-title">
            <span class="unlock-wash" aria-hidden="true" />
            <BeelyMark pose="pleased" :size="112" />
            <h2 id="unlock-title" class="unlock-title">
                {{ __('Turn customers into regulars') }}
            </h2>
            <p>
                {{
                    __(
                        'Know who your customers are, bring them back, and see that your rewards pay off.',
                    )
                }}
            </p>
            <a class="unlock-btn" :href="planUrl ?? undefined">
                {{ __('Get Loyalty') }}
            </a>
        </section>
    </div>
</template>
