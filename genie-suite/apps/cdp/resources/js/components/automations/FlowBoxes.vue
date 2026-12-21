<script setup lang="ts">
import { IconChevronRight } from '@tabler/icons-vue';
import type { Component } from 'vue';
import { __ } from '@/i18n';
import { sendChannelLabel } from '@/messaging';
import type { SendChannel } from '@/messaging';

/**
 * The Flow's boxes (`flowHtml`, `autoFlowHtml`): an Automation top to bottom as it runs for one Member, each box its
 * label, its value and a line under it; the Message box lists the channels in the Tenant's order, each Member getting
 * the first that reaches them, those not chosen greyed. In the builder (`build`) a box with a step opens it, and on its
 * Review (`review`) each such box has its Edit; there a channel's Members a month, or "Not chosen", stand in a column
 * on the right. On the Automation's page (`read`) it is read only, with no counts: a channel not chosen says so after
 * its name ("SMS, not chosen").
 */
export type FlowBox = { key: string; icon: Component; label: string; step: string | null; value: string | null; sub?: string };

/** `value`: what the channel shows beside its name when chosen, such as its Members a month. */
export type FlowChannel = { channel: SendChannel; on: boolean; value: string };

const props = defineProps<{ boxes: FlowBox[]; channels: FlowChannel[]; mode: 'build' | 'review' | 'read'; active?: string | null }>();
const emit = defineEmits<{ go: [step: string] }>();

const opens = (box: FlowBox): boolean => props.mode === 'build' && box.step !== null;
</script>

<template>
    <div class="fl" :class="{ 'fl-rv': mode !== 'build' }" data-test="flow">
        <template v-for="(box, index) in boxes" :key="box.key">
            <span v-if="index > 0" class="fl-ln" aria-hidden="true" />
            <component
                :is="opens(box) ? 'button' : 'div'"
                :type="opens(box) ? 'button' : undefined"
                class="fl-b"
                :class="{ on: opens(box) && box.step === active }"
                :aria-label="opens(box) ? __(':label: go to this step', { label: box.label }) : undefined"
                :data-test="`flow-${box.key}`"
                @click="opens(box) && box.step ? emit('go', box.step) : undefined"
            >
                <span class="fl-h">
                    <span class="fl-ic"><component :is="box.icon" :size="14" aria-hidden="true" /></span>
                    <b>{{ box.label }}</b>
                    <span v-if="opens(box)" class="fl-go"><IconChevronRight :size="14" aria-hidden="true" /></span>
                    <button
                        v-if="box.step && mode === 'review'"
                        type="button"
                        class="lnk-btn fl-ed"
                        :aria-label="__('Edit :label', { label: box.label })"
                        :data-test="`edit-${box.step}`"
                        @click="emit('go', box.step)"
                    >
                        {{ __('Edit') }}
                    </button>
                </span>
                <span class="fl-v">
                    <span v-if="box.value === null" class="fl-na">{{ __('Not set') }}</span>
                    <span v-else-if="box.key === 'message'" class="fl-chs">
                        <span v-for="({ channel, on, value }, number) in channels" :key="channel" class="fl-ch" :class="{ off: !on, 'fl-ch--read': mode === 'read' }" :data-test="`flow-${channel}`">
                            <span class="fl-n">{{ number + 1 }}</span>
                            <span v-if="mode === 'read'" class="fl-cn">{{ on ? sendChannelLabel(channel) : __(':channel, not chosen', { channel: sendChannelLabel(channel) }) }}</span>
                            <template v-else>
                                <span class="fl-cn">{{ sendChannelLabel(channel) }}</span>
                                <span class="fl-cv tabular-nums">{{ on ? value : __('Not chosen') }}</span>
                            </template>
                        </span>
                    </span>
                    <template v-else>{{ box.value }}</template>
                </span>
                <span v-if="box.sub" class="fl-s">{{ box.sub }}</span>
            </component>
        </template>
    </div>
</template>
