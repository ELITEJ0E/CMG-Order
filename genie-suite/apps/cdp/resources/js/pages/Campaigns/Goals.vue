<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { IconLayoutGrid, IconPencil, IconRefresh, IconRotate2, IconSearch, IconSpeakerphone, IconTrendingUp, IconUserPlus } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import type { Component } from 'vue';
import { coverWhenText, DUPLICATE, goalGroupLabel, goals, judgedOn } from '@/campaignBuilder';
import type { Goal, GoalGroup, GoalKey } from '@/campaignBuilder';
import Dropdown from '@/components/form/Dropdown.vue';
import type { DropdownOption } from '@/components/form/types';
import { __ } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { isPlainClick, openRecord } from '@/records';

type Cover = { trigger: string; automation: { id: number; name: string; on: boolean } | null };

/**
 * Add Campaign (CDP prototype v1.1 `add-campaign.html`, K5): the goal picker. A rail of the goal groups with a search,
 * a gallery of goals, and a bar pinned under them with the picked goal's line and its actions. A goal sets up the
 * builder's segment, message and timing; anything can change before it goes out. For Win Back and First-Timers the bar
 * names the Automation that already covers it: on (Edit it), off (Turn it on) or not set up (Set Up Automation), with
 * Create One-Off Campaign the main action in each.
 */
const props = defineProps<{
    goal: string | null;
    /** Back from the builder's Change goal: the next pick keeps what still applies. */
    change: boolean;
    covers: Partial<Record<GoalKey, Cover>>;
    past: { id: number; name: string; goal: GoalKey }[];
}>();

type Tile = { key: GoalKey | 'duplicate'; group: GoalGroup; name: string; blurb: string; judge: string; icon: Component; alt: boolean };

const tiles = computed<Tile[]>(() => [
    ...goals().map((goal: Goal): Tile => ({ ...goal, alt: !!goal.alt })),
    { ...DUPLICATE, name: __('Duplicate a past campaign'), blurb: __('Starts with everything it used.'), judge: __('the same metric as the original'), alt: true },
]);

const GROUP_ICONS: Record<GoalGroup | 'all', Component> = { all: IconLayoutGrid, back: IconRotate2, more: IconTrendingUp, grow: IconUserPlus, other: IconPencil };
const groups: (GoalGroup | 'all')[] = ['all', 'back', 'more', 'grow', 'other'];

const group = ref<GoalGroup | 'all'>('all');
const search = ref('');
const picked = ref<GoalKey | 'duplicate' | null>((props.goal as GoalKey | null) ?? null);
const copy = ref<number | ''>('');

const shown = computed(() => {
    const words = search.value.trim().toLowerCase();

    return tiles.value.filter((tile) => (group.value === 'all' || tile.group === group.value) && (words === '' || `${tile.name} ${tile.blurb} ${tile.judge}`.toLowerCase().includes(words)));
});

const count = (one: GoalGroup | 'all'): number => (one === 'all' ? tiles.value.length : tiles.value.filter((tile) => tile.group === one).length);

const tile = computed(() => tiles.value.find((one) => one.key === picked.value) ?? null);
const cover = computed(() => (picked.value && picked.value !== 'duplicate' ? (props.covers[picked.value] ?? null) : null));
const goalNames = computed(() => new Map(goals().map((goal) => [goal.key, goal.name])));
/** Each past campaign with its goal's name under it (v1.1 `add-campaign.html` 83). */
const pastOptions = computed<DropdownOption<number>[]>(() => props.past.map((one) => ({ value: one.id, label: one.name, sub: goalNames.value.get(one.goal) })));
const copied = computed(() => props.past.find((one) => one.id === copy.value) ?? null);

/** A covered goal's Create One-Off Campaign says so (`&oneoff=1`), so the builder does not ask again (v1.1 `oneOff`). */
function build(goal: GoalKey, oneOff = false): void {
    router.visit(`/campaigns/build?goal=${goal}${props.change ? '&keep=1' : ''}${oneOff ? '&oneoff=1' : ''}`);
}

function duplicate(): void {
    if (copy.value !== '') {
        router.visit(`/campaigns/build?copy=${copy.value}`);
    }
}

/** Turn On, as the Automations list's switch does: on at once. */
function turnOn(id: number): void {
    router.post(`/automations/${id}/resume`, {}, { preserveScroll: true, preserveState: true });
}

/** The Automation named in the bar opens in its slide-in, as a record does (v1.1 `openAuto`). */
function openAutomation(event: MouseEvent, automation: { id: number; name: string }): void {
    if (!isPlainClick(event)) {
        return;
    }

    event.preventDefault();
    openRecord(`/automations/${automation.id}`, { title: automation.name, opener: event.currentTarget as HTMLElement });
}

</script>

<template>
    <CdpLayout :title="__('Add Campaign')" back-href="/campaigns" :trail="{ list: __('All Campaigns'), href: '/campaigns', kind: __('Campaign'), tile: 'camp', icon: IconSpeakerphone }">
        <div class="ac-lead"><h2>{{ __('What do you want this campaign to do?') }}</h2></div>

        <div class="ac-shell" data-test="goal-picker">
            <aside class="ac-rail" :aria-label="__('Goal groups')">
                <div class="ac-search">
                    <IconSearch :size="15" aria-hidden="true" />
                    <input v-model="search" type="search" :placeholder="__('Search goals')" :aria-label="__('Search goals')" autocomplete="off" data-test="goal-search" />
                </div>
                <div class="ac-cats">
                    <button
                        v-for="one in groups"
                        :key="one"
                        type="button"
                        class="ac-cat"
                        :class="{ on: group === one }"
                        :aria-pressed="group === one"
                        :data-test="`goal-group-${one}`"
                        @click="group = one"
                    >
                        <span class="ac-cic"><component :is="GROUP_ICONS[one]" :size="14" aria-hidden="true" /></span>
                        <span>{{ goalGroupLabel(one) }}</span>
                        <span class="ac-cnt">{{ count(one) }}</span>
                    </button>
                </div>
                <p class="ac-foot">{{ __('A goal sets up the segment, offer and message. You can change any of it.') }}</p>
            </aside>

            <div class="ac-main">
                <div class="ac-hd">
                    <h3>{{ search.trim() ? __('Results for ":words"', { words: search.trim() }) : goalGroupLabel(group) }}</h3>
                    <span>{{ shown.length === 1 ? __('1 goal') : __(':count goals', { count: shown.length }) }}</span>
                </div>
                <div class="ac-grid">
                    <button
                        v-for="one in shown"
                        :key="one.key"
                        type="button"
                        class="ac-card"
                        :class="{ alt: one.alt, on: picked === one.key }"
                        :aria-pressed="picked === one.key"
                        :data-test="`goal-${one.key}`"
                        @click="picked = one.key"
                    >
                        <span class="ac-stage"><span class="ac-tile"><component :is="one.icon" :size="22" aria-hidden="true" /></span></span>
                        <span class="ac-name">{{ one.name }}</span>
                    </button>
                    <p v-if="shown.length === 0" class="ac-none">{{ __('No goals match ":words".', { words: search.trim() }) }}</p>
                </div>

                <div class="ac-bar" role="region" :aria-label="__('Picked goal')" data-test="goal-bar">
                    <template v-if="tile === null">
                        <div class="ac-bar-m">
                            <b>{{ __('No goal picked') }}</b><span>{{ __('Pick a goal to see what it tracks.') }}</span>
                        </div>
                        <div class="ac-bar-a"><button type="button" class="page-btn page-btn--sm" data-test="use-goal" disabled>{{ __('Use This Goal') }}</button></div>
                    </template>

                    <template v-else-if="tile.key === 'duplicate'">
                        <div class="ac-bar-m">
                            <b>{{ tile.name }}</b>
                            <span v-if="copied">{{ __('Starts with everything :name used. Tracks the same metric as the original.', { name: copied.name }) }}</span>
                            <span v-else>{{ __('Starts with everything it used. Tracks the same metric as the original.') }}</span>
                        </div>
                        <div class="ac-bar-a">
                            <Dropdown
                                :model-value="copy" @update:model-value="(value) => (copy = value === '' ? '' : Number(value))"
                                :options="pastOptions"
                                :placeholder="past.length ? __('Choose a campaign') : __('No past campaigns yet')"
                                :aria-label="__('Campaign to duplicate')"
                                :disabled="past.length === 0"
                                searchable
                                class="ac-dd"
                                test-id="duplicate-campaign"
                            />
                            <button type="button" class="page-btn page-btn--sm" :disabled="copy === ''" data-test="duplicate" @click="duplicate">{{ __('Duplicate') }}</button>
                        </div>
                    </template>

                    <template v-else-if="cover">
                        <div class="ac-bar-m">
                            <b>{{ tile.name }}</b>
                            <span v-if="cover.automation?.on" data-test="cover-on">
                                <a :href="`/automations/${cover.automation.id}`" class="elink elink--auto" data-test="cover-automation" @click="openAutomation($event, cover.automation)"
                                    ><IconRefresh :size="14" aria-hidden="true" /><span>{{ cover.automation.name }}</span></a
                                >
                                {{ __('already messages these members :when. A one-off leaves out members it messaged in the last 14 days.', { when: coverWhenText(cover.trigger) }) }}
                            </span>
                            <span v-else-if="cover.automation" data-test="cover-off">
                                <a :href="`/automations/${cover.automation.id}`" class="elink elink--auto" data-test="cover-automation" @click="openAutomation($event, cover.automation)"
                                    ><IconRefresh :size="14" aria-hidden="true" /><span>{{ cover.automation.name }}</span></a
                                >
                                {{ __('is off, so nothing goes out :when.', { when: coverWhenText(cover.trigger) }) }}
                            </span>
                            <span v-else data-test="cover-none">{{ __('No automation messages members :when.', { when: coverWhenText(cover.trigger) }) }}</span>
                        </div>
                        <div class="ac-bar-a">
                            <Link v-if="cover.automation?.on" :href="`/automations/${cover.automation.id}`" class="page-btn page-btn--sec page-btn--sm" data-test="cover-edit">
                                {{ __('Edit :name', { name: cover.automation.name }) }}
                            </Link>
                            <button v-else-if="cover.automation" type="button" class="page-btn page-btn--sec page-btn--sm" data-test="cover-turn-on" @click="turnOn(cover.automation.id)">
                                {{ __('Turn On :name', { name: cover.automation.name }) }}
                            </button>
                            <Link v-else :href="`/automations/build?trigger=${cover.trigger}`" class="page-btn page-btn--sec page-btn--sm" data-test="cover-set-up">{{ __('Set Up Automation') }}</Link>
                            <button type="button" class="page-btn page-btn--sm" data-test="use-goal" @click="build(tile.key as GoalKey, true)">{{ __('Create One-Off Campaign') }}</button>
                        </div>
                    </template>

                    <template v-else>
                        <div class="ac-bar-m">
                            <b>{{ tile.name }}</b><span>{{ tile.blurb }} {{ __('Tracks :what.', { what: judgedOn(tile.judge) }) }}</span>
                        </div>
                        <div class="ac-bar-a">
                            <button type="button" class="page-btn page-btn--sm" data-test="use-goal" @click="build(tile.key as GoalKey)">{{ __('Use This Goal') }}</button>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </CdpLayout>
</template>
