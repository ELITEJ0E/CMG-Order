<script setup lang="ts">
import { Bubble, BubbleContent } from '@genie/ui/components/bubble';
import { Message, MessageContent } from '@genie/ui/components/message';
import BeelyMark from '@/components/ask/BeelyMark.vue';
import { __ } from '@/i18n';

/**
 * Beely at work on a reply, before its first words arrive: a line where the
 * answer will start, drawn as Beely's text replies are (a ghost bubble, no
 * fill): Beely's mark, "Beely is thinking" in the quiet ink and three dots in
 * Beely blue that rise in turn, still under reduced motion.
 */
</script>

<template>
    <Message align="start">
        <MessageContent>
            <Bubble align="start" variant="ghost">
                <BubbleContent>
                    <p class="ask-thinking" role="status">
                        <BeelyMark :size="20" />
                        <span>{{ __('Beely is thinking') }}</span>
                        <span class="ask-thinking-dots" aria-hidden="true">
                            <i />
                            <i />
                            <i />
                        </span>
                    </p>
                </BubbleContent>
            </Bubble>
        </MessageContent>
    </Message>
</template>
